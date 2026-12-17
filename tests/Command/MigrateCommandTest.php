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
            $countQuery->expects(static::once())->method('getSingleScalarResult')->willReturn('3');

            $countQb = $this->createMock(QueryBuilder::class);
            $countQb->expects(static::once())->method('select')->with('COUNT(t.id)')->willReturnSelf();
            $countQb->expects(static::once())->method('getQuery')->willReturn($countQuery);

            $firstIdsQuery = $this->createMock(Query::class);
            $firstIdsQuery->expects(static::once())->method('getSingleColumnResult')->willReturn(['uuid-001', 'uuid-002', 'uuid-003']);

            $firstIdsQb = $this->createMock(QueryBuilder::class);
            $firstIdsQb->expects(static::once())->method('select')->with('t.id')->willReturnSelf();
            $firstIdsQb->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
            $firstIdsQb->expects(static::once())->method('setMaxResults')->with(100)->willReturnSelf();
            $firstIdsQb->expects(static::once())->method('getQuery')->willReturn($firstIdsQuery);

            $entitiesQuery = $this->createMock(Query::class);
            $entitiesQuery->expects(static::once())->method('getResult')->willReturn([$item1, $item2, $alreadyMigrated]);

            $entitiesQb = $this->createMock(QueryBuilder::class);
            $entitiesQb->expects(static::once())->method('where')->with('t.id IN (:ids)')->willReturnSelf();
            $entitiesQb->expects(static::once())->method('setParameter')->with('ids', ['uuid-001', 'uuid-002', 'uuid-003'])->willReturnSelf();
            $entitiesQb->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
            $entitiesQb->expects(static::once())->method('getQuery')->willReturn($entitiesQuery);

            $secondIdsQuery = $this->createMock(Query::class);
            $secondIdsQuery->expects(static::once())->method('getSingleColumnResult')->willReturn([]);

            $secondIdsQb = $this->createMock(QueryBuilder::class);
            $secondIdsQb->expects(static::once())->method('select')->with('t.id')->willReturnSelf();
            $secondIdsQb->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
            $secondIdsQb->expects(static::once())->method('setMaxResults')->with(100)->willReturnSelf();
            $secondIdsQb->expects(static::once())->method('where')->with('t.id > :lastId')->willReturnSelf();
            $secondIdsQb->expects(static::once())->method('setParameter')->with('lastId', 'uuid-003')->willReturnSelf();
            $secondIdsQb->expects(static::once())->method('getQuery')->willReturn($secondIdsQuery);

            $repository = $this->createMock(EntityRepository::class);
            $repository->expects(static::exactly(4))
                ->method('createQueryBuilder')
                ->with('t')
                ->willReturnOnConsecutiveCalls($countQb, $firstIdsQb, $entitiesQb, $secondIdsQb)
            ;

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

    public function testExecuteWhenEmpty(): void
    {
        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('getName')->willReturn(MigrateChildFixture::class);
        $metadata->method('getPropertyAccessors')->willReturn([
            'id' => null,
            'legacyAvatar' => null,
            'parentSingle' => null,
        ]);
        $metadata->method('getIdentifierFieldNames')->willReturn(['id']);

        $factory = $this->createMock(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn([$metadata]);

        $countQuery = $this->createMock(Query::class);
        $countQuery->expects(static::once())->method('getSingleScalarResult')->willReturn('0');

        $countQb = $this->createMock(QueryBuilder::class);
        $countQb->expects(static::once())->method('select')->with('COUNT(t.id)')->willReturnSelf();
        $countQb->expects(static::once())->method('getQuery')->willReturn($countQuery);

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(static::once())->method('createQueryBuilder')->with('t')->willReturn($countQb);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);
        $entityManager->method('getClassMetadata')->with(MigrateChildFixture::class)->willReturn($metadata);
        $entityManager->method('getRepository')->with(MigrateChildFixture::class)->willReturn($repository);
        $entityManager->expects(static::never())->method('flush');
        $entityManager->expects(static::never())->method('clear');

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn([$entityManager]);
        $registry->method('getManagerForClass')->with(MigrateChildFixture::class)->willReturn($entityManager);

        $ruleRegistry = $this->createMock(RuleRegistry::class);
        $ruleRegistry->method('aliases')->willReturn(['avatar']);

        $command = new MigrateCommand($registry, $ruleRegistry, $this->createMock(MediaManagerInterface::class), sys_get_temp_dir());
        $tester = new CommandTester($command);
        $exitCode = $tester->execute([
            'entity-class' => MigrateChildFixture::class,
            'from-field' => 'legacyAvatar',
            'to-field' => 'parentSingle',
            'rule-alias' => 'avatar',
        ]);

        static::assertSame(Command::SUCCESS, $exitCode);
        static::assertStringContainsString('A total of 0 items, 0 items was migrated.', $tester->getDisplay());
    }

    public function testFetchEntityBatchesWithSingleIdentifierAcrossMultipleBatches(): void
    {
        $e1 = new MigrateChildFixture('1');
        $e2 = new MigrateChildFixture('2');
        $e3 = new MigrateChildFixture('3');

        // Batch 1 IDs: [1, 2]
        $idsQuery1 = $this->createMock(Query::class);
        $idsQuery1->expects(static::once())->method('getSingleColumnResult')->willReturn([1, 2]);
        $idsQb1 = $this->createMock(QueryBuilder::class);
        $idsQb1->expects(static::once())->method('select')->with('t.id')->willReturnSelf();
        $idsQb1->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
        $idsQb1->expects(static::once())->method('setMaxResults')->with(2)->willReturnSelf();
        $idsQb1->expects(static::never())->method('where');
        $idsQb1->expects(static::once())->method('getQuery')->willReturn($idsQuery1);

        $entitiesQuery1 = $this->createMock(Query::class);
        $entitiesQuery1->expects(static::once())->method('getResult')->willReturn([$e1, $e2]);
        $entitiesQb1 = $this->createMock(QueryBuilder::class);
        $entitiesQb1->expects(static::once())->method('where')->with('t.id IN (:ids)')->willReturnSelf();
        $entitiesQb1->expects(static::once())->method('setParameter')->with('ids', [1, 2])->willReturnSelf();
        $entitiesQb1->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
        $entitiesQb1->expects(static::once())->method('getQuery')->willReturn($entitiesQuery1);

        // Batch 2 IDs: [3] (where t.id > 2)
        $idsQuery2 = $this->createMock(Query::class);
        $idsQuery2->expects(static::once())->method('getSingleColumnResult')->willReturn([3]);
        $idsQb2 = $this->createMock(QueryBuilder::class);
        $idsQb2->expects(static::once())->method('select')->with('t.id')->willReturnSelf();
        $idsQb2->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
        $idsQb2->expects(static::once())->method('setMaxResults')->with(2)->willReturnSelf();
        $idsQb2->expects(static::once())->method('where')->with('t.id > :lastId')->willReturnSelf();
        $idsQb2->expects(static::once())->method('setParameter')->with('lastId', 2)->willReturnSelf();
        $idsQb2->expects(static::once())->method('getQuery')->willReturn($idsQuery2);

        $entitiesQuery2 = $this->createMock(Query::class);
        $entitiesQuery2->expects(static::once())->method('getResult')->willReturn([$e3]);
        $entitiesQb2 = $this->createMock(QueryBuilder::class);
        $entitiesQb2->expects(static::once())->method('where')->with('t.id IN (:ids)')->willReturnSelf();
        $entitiesQb2->expects(static::once())->method('setParameter')->with('ids', [3])->willReturnSelf();
        $entitiesQb2->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
        $entitiesQb2->expects(static::once())->method('getQuery')->willReturn($entitiesQuery2);

        // Batch 3 IDs: [] (where t.id > 3)
        $idsQuery3 = $this->createMock(Query::class);
        $idsQuery3->expects(static::once())->method('getSingleColumnResult')->willReturn([]);
        $idsQb3 = $this->createMock(QueryBuilder::class);
        $idsQb3->expects(static::once())->method('select')->with('t.id')->willReturnSelf();
        $idsQb3->expects(static::once())->method('orderBy')->with('t.id', 'ASC')->willReturnSelf();
        $idsQb3->expects(static::once())->method('setMaxResults')->with(2)->willReturnSelf();
        $idsQb3->expects(static::once())->method('where')->with('t.id > :lastId')->willReturnSelf();
        $idsQb3->expects(static::once())->method('setParameter')->with('lastId', 3)->willReturnSelf();
        $idsQb3->expects(static::once())->method('getQuery')->willReturn($idsQuery3);

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(static::exactly(5))
            ->method('createQueryBuilder')
            ->with('t')
            ->willReturnOnConsecutiveCalls($idsQb1, $entitiesQb1, $idsQb2, $entitiesQb2, $idsQb3)
        ;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(MigrateChildFixture::class)->willReturn($repository);

        /** @var iterable<int, array<int, object>> $iterable */
        $iterable = $this->invoke($this->createCommand(), 'fetchEntityBatches', $entityManager, MigrateChildFixture::class, ['id'], 2);
        $batches = iterator_to_array($iterable);

        static::assertSame([[$e1, $e2], [$e3]], $batches);
    }

    public function testFetchEntityBatchesWithCompositeIdentifiersAcrossMultipleBatches(): void
    {
        $e1 = new MigrateChildFixture('1');
        $e2 = new MigrateChildFixture('2');
        $e3 = new MigrateChildFixture('3');

        // Batch 1 (offset 0, limit 2) -> returns 2 items (full batch, continues)
        $query1 = $this->createMock(Query::class);
        $query1->expects(static::once())->method('getResult')->willReturn([$e1, $e2]);
        $qb1 = $this->createMock(QueryBuilder::class);
        $qb1->expects(static::once())->method('setFirstResult')->with(0)->willReturnSelf();
        $qb1->expects(static::once())->method('setMaxResults')->with(2)->willReturnSelf();
        $orderCalls1 = [];
        $qb1->expects(static::exactly(2))->method('addOrderBy')->willReturnCallback(static function (string $sort, string $order) use ($qb1, &$orderCalls1): QueryBuilder {
            $orderCalls1[] = [$sort, $order];

            return $qb1;
        });
        $qb1->expects(static::once())->method('getQuery')->willReturn($query1);

        // Batch 2 (offset 2, limit 2) -> returns 1 item (< batchSize, terminates without 3rd query!)
        $query2 = $this->createMock(Query::class);
        $query2->expects(static::once())->method('getResult')->willReturn([$e3]);
        $qb2 = $this->createMock(QueryBuilder::class);
        $qb2->expects(static::once())->method('setFirstResult')->with(2)->willReturnSelf();
        $qb2->expects(static::once())->method('setMaxResults')->with(2)->willReturnSelf();
        $qb2->expects(static::exactly(2))->method('addOrderBy')->willReturnSelf();
        $qb2->expects(static::once())->method('getQuery')->willReturn($query2);

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(static::exactly(2))
            ->method('createQueryBuilder')
            ->with('t')
            ->willReturnOnConsecutiveCalls($qb1, $qb2)
        ;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->with(MigrateChildFixture::class)->willReturn($repository);

        /** @var iterable<int, array<int, object>> $iterable */
        $iterable = $this->invoke($this->createCommand(), 'fetchEntityBatches', $entityManager, MigrateChildFixture::class, ['tenantId', 'code'], 2);
        $batches = iterator_to_array($iterable);

        static::assertSame([[$e1, $e2], [$e3]], $batches);
        static::assertSame([['t.tenantId', 'ASC'], ['t.code', 'ASC']], $orderCalls1);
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
