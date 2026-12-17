<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Command;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\Persistence\ManagerRegistry;
use Siganushka\GenericBundle\Utils\ClassUtils;
use Siganushka\MediaBundle\MediaManagerInterface;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\MediaBundle\RuleRegistry;
use Siganushka\MediaBundle\Utils\FileUtils;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\PropertyAccess\PropertyAccess;

#[AsCommand('siganushka:media:migrate', 'Migrate existing media data to SiganushkaMediaBundle.')]
class MigrateCommand extends Command
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        private readonly RuleRegistry $ruleRegistry,
        private readonly MediaManagerInterface $mediaManager,
        private readonly string $storageDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('entity-class', InputArgument::OPTIONAL, 'Which entity do you want to migrate (fully-qualified class name)?')
            ->addArgument('from-field', InputArgument::OPTIONAL, 'Which field do you want to migrate from?')
            ->addArgument('to-field', InputArgument::OPTIONAL, 'Which field do you want to migrate to?')
            ->addArgument('rule-alias', InputArgument::OPTIONAL, 'Which rule to use?')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $entities = $this->getEntities();

        /** @var class-string */
        $entityClass = $this->getArgumentForAsk('entity-class', $input, $output, array_keys($entities), false);
        $fromField = $this->getArgumentForAsk('from-field', $input, $output, $entities[$entityClass] ?? []);
        $toField = $this->getArgumentForAsk('to-field', $input, $output, $entities[$entityClass] ?? []);
        $ruleAlias = $this->getArgumentForAsk('rule-alias', $input, $output, $this->ruleRegistry->aliases());

        /** @var EntityManagerInterface|null */
        $entityManager = $this->managerRegistry->getManagerForClass($entityClass);
        if (null === $entityManager) {
            throw new \InvalidArgumentException(\sprintf('Unable to get manager from entity class "%s".', $entityClass));
        }

        if (!\in_array($fromField, $entities[$entityClass] ?? [])) {
            throw new \InvalidArgumentException(\sprintf('The "from-field" with value "%s" is not mapped for "%s".', $fromField, $entityClass));
        }

        if (!\in_array($toField, $entities[$entityClass] ?? [])) {
            throw new \InvalidArgumentException(\sprintf('The "to-field" with value "%s" is not mapped for "%s".', $toField, $entityClass));
        }

        $classMetadata = $entityManager->getClassMetadata($entityClass);
        $identifierFields = $classMetadata->getIdentifierFieldNames();

        $countExpr = 1 === \count($identifierFields) ? \sprintf('COUNT(t.%s)', $identifierFields[0]) : 'COUNT(1)';
        $total = (int) $entityManager->getRepository($entityClass)
            ->createQueryBuilder('t')
            ->select($countExpr)
            ->getQuery()
            ->getSingleScalarResult()
        ;

        $batches = 0 === $total ? [] : $this->fetchEntityBatches($entityManager, $entityClass, $identifierFields, self::BATCH_SIZE);

        $current = $successfully = 0;
        $propertyAccessor = PropertyAccess::createPropertyAccessor();

        foreach ($batches as $batch) {
            foreach ($batch as $entity) {
                ++$current;

                /** @var array<string, int|string> */
                $identifiers = $classMetadata->getIdentifierValues($entity);
                $identifiersAsString = implode('-', $identifiers);

                $message = \sprintf('[%d/%d] #%s Execute migrate from %s::%s -> %s',
                    $current,
                    $total,
                    $identifiersAsString,
                    $entityClass,
                    $fromField,
                    $toField,
                );

                try {
                    $toValue = $propertyAccessor->getValue($entity, $toField);
                } catch (\Throwable) {
                    $toValue = null;
                }

                if ($toValue instanceof MediaInterface || ($toValue instanceof Collection && $toValue->count())) {
                    $output->writeln(\sprintf('<comment>%s already migrated.</comment>', $message));
                    continue;
                }

                try {
                    $fromValue = $propertyAccessor->getValue($entity, $fromField);
                } catch (\Throwable) {
                    $fromValue = null;
                }

                if (null === $fromValue) {
                    $output->writeln(\sprintf('<comment>%s value is empty.</comment>', $message));
                    continue;
                }

                if (!\is_string($fromValue)) {
                    $output->writeln(\sprintf('<comment>%s invalid value.</comment>', $message));
                    continue;
                }

                try {
                    $media = $this->mediaManager->save($ruleAlias, $this->createFile($fromValue));
                } catch (\Throwable $th) {
                    $output->writeln(\sprintf('<comment>%s unable to migrate (%s).</comment>', $message, $th->getMessage()));
                    continue;
                }

                $isCollection = $this->isCollectionField($classMetadata, $entity, $toField);
                $propertyAccessor->setValue($entity, $toField, $isCollection ? [$media] : $media);

                $entityManager->persist($media);
                $entityManager->flush();

                $output->writeln(\sprintf('<info>%s is successfully.</info>', $message));
                ++$successfully;
            }

            $entityManager->clear();
        }

        $output->writeln(\sprintf('<info>A total of %d items, %d items was migrated.</info>', $total, $successfully));

        return Command::SUCCESS;
    }

    protected function getArgumentForAsk(string $name, InputInterface $input, OutputInterface $output, array $autocompleterValues = [], bool $appendAutocompleterValuesToDesc = true): string
    {
        /** @var string|null */
        $value = $input->getArgument($name);
        if (null !== $value) {
            return $value;
        }

        $argument = $this->getDefinition()->getArgument($name);
        $description = $argument->getDescription();
        if ($appendAutocompleterValuesToDesc) {
            $description .= \sprintf(' (%s)', implode(' | ', $autocompleterValues));
        }

        $question = new Question($description);
        $question->setAutocompleterValues($autocompleterValues);
        $question->setMaxAttempts(3);

        $style = new SymfonyStyle($input, $output);
        /** @var string */
        $anwser = $style->askQuestion($question);

        return $anwser;
    }

    protected function createFile(string $value): string
    {
        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        }

        if (str_contains($value, '://')) {
            return FileUtils::createFromUrl($value);
        }

        $originFile = Path::join($this->storageDir, $value);
        if (!is_file($originFile)) {
            throw new \InvalidArgumentException('invalid file like');
        }

        [$name, $ext] = FileUtils::splitNameAndExtension($originFile);
        $basename = '' !== $ext ? \sprintf('%s.%s', $name, $ext) : $name;

        $targetFile = \sprintf('%s/%s', sys_get_temp_dir(), $basename);
        (new Filesystem())->copy($originFile, $targetFile, true);

        return $targetFile;
    }

    /**
     * @param ClassMetadata<object> $classMetadata
     */
    private function isCollectionField(ClassMetadata $classMetadata, object $entity, string $field): bool
    {
        if ($classMetadata->hasAssociation($field)) {
            return $classMetadata->isCollectionValuedAssociation($field);
        }

        $refClass = new \ReflectionClass(ClassUtils::getRealClass($entity));
        while ($refClass && !$refClass->hasProperty($field)) {
            $refClass = $refClass->getParentClass();
        }

        if (!$refClass) {
            return false;
        }

        $type = $refClass->getProperty($field)->getType();
        $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : null;

        return null !== $typeName && is_a($typeName, Collection::class, true);
    }

    /**
     * @param class-string       $entityClass
     * @param array<int, string> $identifierFields
     *
     * @return iterable<int, array<int, object>>
     */
    private function fetchEntityBatches(EntityManagerInterface $entityManager, string $entityClass, array $identifierFields, int $batchSize): iterable
    {
        $repository = $entityManager->getRepository($entityClass);

        if (1 === \count($identifierFields)) {
            $idField = $identifierFields[0];
            $lastId = null;

            while (true) {
                $idsQb = $repository->createQueryBuilder('t')
                    ->select(\sprintf('t.%s', $idField))
                    ->orderBy(\sprintf('t.%s', $idField), 'ASC')
                    ->setMaxResults($batchSize)
                ;

                if (null !== $lastId) {
                    $idsQb
                        ->where(\sprintf('t.%s > :lastId', $idField))
                        ->setParameter('lastId', $lastId)
                    ;
                }

                /** @var list<int|string> $ids */
                $ids = $idsQb->getQuery()->getSingleColumnResult();
                if ([] === $ids) {
                    break;
                }

                $lastId = end($ids);

                /** @var array<int, object> $entities */
                $entities = $repository->createQueryBuilder('t')
                    ->where(\sprintf('t.%s IN (:ids)', $idField))
                    ->setParameter('ids', $ids)
                    ->orderBy(\sprintf('t.%s', $idField), 'ASC')
                    ->getQuery()
                    ->getResult()
                ;

                yield $entities;
            }

            return;
        }

        $offset = 0;
        while (true) {
            $qb = $repository->createQueryBuilder('t')
                ->setFirstResult($offset)
                ->setMaxResults($batchSize)
            ;

            foreach ($identifierFields as $idField) {
                $qb->addOrderBy(\sprintf('t.%s', $idField), 'ASC');
            }

            /** @var array<int, object> $entities */
            $entities = $qb->getQuery()->getResult();
            if ([] === $entities) {
                break;
            }

            yield $entities;

            if (\count($entities) < $batchSize) {
                break;
            }

            $offset += \count($entities);
        }
    }

    protected function getEntities(): array
    {
        $entities = [];
        foreach ($this->managerRegistry->getManagers() as $em) {
            /** @var ClassMetadataFactory */
            $factory = $em->getMetadataFactory();
            foreach ($factory->getAllMetadata() as $metadata) {
                $name = $metadata->getName();
                if ($metadata->isMappedSuperclass
                    || $metadata->isEmbeddedClass
                    || is_subclass_of($name, MediaInterface::class, true)) {
                    continue;
                }

                $entities[$name] = array_keys($metadata->getPropertyAccessors());
            }
        }

        // Sort by class name
        ksort($entities);

        return $entities;
    }
}
