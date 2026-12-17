<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Command;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\MediaBundle\Command\MigrateCommand;
use Siganushka\MediaBundle\MediaManagerInterface;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\MediaBundle\RuleRegistry;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class MigrateCommandTest extends TestCase
{
    public function testGetEntities(): void
    {
        $normal = new ClassMetadata(\stdClass::class);
        $sorted = new ClassMetadata(\ArrayObject::class);

        $mappedSuperclass = new ClassMetadata(\SplStack::class);
        $mappedSuperclass->isMappedSuperclass = true;

        $embedded = new ClassMetadata(\SplQueue::class);
        $embedded->isEmbeddedClass = true;

        $media = new ClassMetadata(TestMedia::class);

        $factory = $this->createMock(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn([$normal, $mappedSuperclass, $embedded, $media, $sorted]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn([$entityManager]);

        /** @var array<string, array<int, string>> $entities */
        $entities = $this->invoke($this->createCommand($registry), 'getEntities');

        static::assertSame([\ArrayObject::class, \stdClass::class], array_keys($entities));
    }

    public function testGetArgumentForAskReturnsProvidedArgument(): void
    {
        $input = $this->createMock(InputInterface::class);
        $input->expects(static::once())
            ->method('getArgument')
            ->with('rule-alias')
            ->willReturn('foo')
        ;

        static::assertSame('foo', $this->invoke(
            $this->createCommand(),
            'getArgumentForAsk',
            'rule-alias',
            $input,
            $this->createMock(OutputInterface::class),
            ['foo', 'bar']
        ));
    }

    public function testCreateFileFromStorageDir(): void
    {
        $storageDir = \sprintf('%s/media_migrate_%s', sys_get_temp_dir(), uniqid());
        mkdir($storageDir.'/images', 0o777, true);
        file_put_contents($storageDir.'/images/foo.jpg', 'test content');

        $target = $this->invoke($this->createCommand(storageDir: $storageDir), 'createFile', 'images/foo.jpg');

        static::assertIsString($target);
        static::assertSame('foo.jpg', pathinfo($target, \PATHINFO_BASENAME));
        static::assertSame('test content', file_get_contents($target));

        @unlink($target);
        (new Filesystem())->remove($storageDir);
    }

    public function testCreateFileWithMissingFileException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid file like');

        $this->invoke($this->createCommand(), 'createFile', 'not-exists.jpg');
    }

    public function testIsCollectionFieldSupportsInheritedPrivatePropertiesAndAssociations(): void
    {
        $command = $this->createCommand();
        $entity = new MigrateChildFixture();

        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('hasAssociation')->willReturnCallback(static fn (string $field): bool => 'assocMedias' === $field);
        $metadata->method('isCollectionValuedAssociation')->with('assocMedias')->willReturn(true);

        static::assertTrue($this->invoke($command, 'isCollectionField', $metadata, $entity, 'assocMedias'));
        static::assertTrue($this->invoke($command, 'isCollectionField', $metadata, $entity, 'parentCollection'));
        static::assertFalse($this->invoke($command, 'isCollectionField', $metadata, $entity, 'parentSingle'));
        static::assertFalse($this->invoke($command, 'isCollectionField', $metadata, $entity, 'nonExistentVirtualSetter'));
    }

    public function testExecuteInBatchesWithStringIdentifiers(): void
    {
        $storageDir = \sprintf('%s/media_migrate_exec_%s', sys_get_temp_dir(), uniqid());
        mkdir($storageDir, 0o777, true);
        file_put_contents($storageDir.'/a.jpg', 'image-a');

        try {
            $item1 = new MigrateChildFixture('uuid-001', 'a.jpg');
            $item2 = new MigrateChildFixture('uuid-002', null);
            $alreadyMigrated = new MigrateChildFixture('uuid-003', 'a.jpg');
            $alreadyMigrated->setParentSingle(new TestMedia());

            $metadata = $this->createMock(ClassMetadata::class);
            $metadata->method('getName')->willReturn(MigrateChildFixture::class);
            $metadata->method('getPropertyAccessors')->willReturn([
                'id' => null,
                'legacyAvatar' => null,
                'parentSingle' => null,
            ]);
            $metadata->method('getIdentifierFieldNames')->willReturn(['id']);
            $metadata->method('getIdentifierValues')->willReturnCallback(
                static fn (MigrateChildFixture $entity): array => ['id' => $entity->getId()]
            );
            $metadata->method('hasAssociation')->willReturn(false);

            $factory = $this->createMock(ClassMetadataFactory::class);
            $factory->method('getAllMetadata')->willReturn([$metadata]);

            $countQuery = $this->createMock(Query::class);
            $countQuery->method('getSingleScalarResult')->willReturn(3);

            $idsQuery1 = $this->createMock(Query::class);
            $idsQuery1->method('getSingleColumnResult')->willReturn(['uuid-001', 'uuid-002', 'uuid-003']);

            $idsQuery2 = $this->createMock(Query::class);
            $idsQuery2->method('getSingleColumnResult')->willReturn([]);

            $entitiesQuery = $this->createMock(Query::class);
            $entitiesQuery->method('getResult')->willReturn([$item1, $item2, $alreadyMigrated]);

            $callIndex = 0;
            $repository = $this->createMock(EntityRepository::class);
            $repository->method('createQueryBuilder')->willReturnCallback(function () use (&$callIndex, $countQuery, $idsQuery1, $entitiesQuery, $idsQuery2): QueryBuilder {
                ++$callIndex;
                $qb = $this->createMock(QueryBuilder::class);
                $qb->method('select')->willReturnSelf();
                $qb->method('where')->willReturnSelf();
                $qb->method('setParameter')->willReturnSelf();
                $qb->method('orderBy')->willReturnSelf();
                $qb->method('setMaxResults')->willReturnSelf();
                $qb->method('getQuery')->willReturn(match ($callIndex) {
                    1 => $countQuery,
                    2 => $idsQuery1,
                    3 => $entitiesQuery,
                    default => $idsQuery2,
                });

                return $qb;
            });

            $entityManager = $this->createMock(EntityManagerInterface::class);
            $entityManager->method('getMetadataFactory')->willReturn($factory);
            $entityManager->method('getClassMetadata')->with(MigrateChildFixture::class)->willReturn($metadata);
            $entityManager->method('getRepository')->with(MigrateChildFixture::class)->willReturn($repository);
            $entityManager->expects(static::once())->method('persist')->with(static::isInstanceOf(TestMedia::class));
            $entityManager->expects(static::once())->method('flush');
            $entityManager->expects(static::once())->method('clear');

            $registry = $this->createMock(ManagerRegistry::class);
            $registry->method('getManagers')->willReturn([$entityManager]);
            $registry->method('getManagerForClass')->with(MigrateChildFixture::class)->willReturn($entityManager);

            $migratedMedia = new TestMedia();
            $mediaManager = $this->createMock(MediaManagerInterface::class);
            $mediaManager->expects(static::once())
                ->method('save')
                ->with('avatar', static::callback(static function (string $tempFile): bool {
                    $exists = is_file($tempFile) && 'a.jpg' === basename($tempFile);
                    @unlink($tempFile);

                    return $exists;
                }))
                ->willReturn($migratedMedia)
            ;

            $ruleRegistry = $this->createMock(RuleRegistry::class);
            $ruleRegistry->method('aliases')->willReturn(['avatar']);

            $command = new MigrateCommand($registry, $ruleRegistry, $mediaManager, $storageDir);
            $tester = new CommandTester($command);
            $exitCode = $tester->execute([
                'entity-class' => MigrateChildFixture::class,
                'from-field' => 'legacyAvatar',
                'to-field' => 'parentSingle',
                'rule-alias' => 'avatar',
            ]);

            $display = $tester->getDisplay();
            static::assertSame(Command::SUCCESS, $exitCode);
            static::assertSame($migratedMedia, $item1->getParentSingle());
            static::assertStringContainsString('[1/3] #uuid-001', $display);
            static::assertStringContainsString('[2/3] #uuid-002', $display);
            static::assertStringContainsString('value is empty.', $display);
            static::assertStringContainsString('[3/3] #uuid-003', $display);
            static::assertStringContainsString('already migrated.', $display);
            static::assertStringContainsString('A total of 3 items, 1 items was migrated.', $display);
        } finally {
            (new Filesystem())->remove($storageDir);
        }
    }

    private function createCommand(?ManagerRegistry $registry = null, ?string $storageDir = null): MigrateCommand
    {
        return new MigrateCommand(
            $registry ?? $this->createMock(ManagerRegistry::class),
            $this->createMock(RuleRegistry::class),
            $this->createMock(MediaManagerInterface::class),
            $storageDir ?? sys_get_temp_dir(),
        );
    }

    private function invoke(MigrateCommand $command, string $method, mixed ...$arguments): mixed
    {
        return (new \ReflectionMethod($command, $method))->invoke($command, ...$arguments);
    }
}

abstract class MigrateParentFixture
{
    /** @var Collection<int, MediaInterface> */
    private Collection $parentCollection;

    private ?MediaInterface $parentSingle = null;

    public function __construct(
        private string $id = '1',
        private ?string $legacyAvatar = null,
    ) {
        $this->parentCollection = new ArrayCollection();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getLegacyAvatar(): ?string
    {
        return $this->legacyAvatar;
    }

    /**
     * @return Collection<int, MediaInterface>
     */
    public function getParentCollection(): Collection
    {
        return $this->parentCollection;
    }

    public function getParentSingle(): ?MediaInterface
    {
        return $this->parentSingle;
    }

    public function setParentSingle(?MediaInterface $parentSingle): void
    {
        $this->parentSingle = $parentSingle;
    }
}

class MigrateChildFixture extends MigrateParentFixture
{
}
