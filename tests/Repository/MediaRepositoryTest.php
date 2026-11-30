<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\MediaBundle\Dto\MediaQueryDto;
use Siganushka\MediaBundle\Repository\MediaRepository;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;

class MediaRepositoryTest extends TestCase
{
    public function testCreateQueryBuilderFromDto(): void
    {
        $repository = $this->createRepository(TestMedia::class);

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderFromDto('m', new MediaQueryDto())->getDQL()
        );

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m WHERE m.name LIKE :name ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderFromDto('m', new MediaQueryDto('foo'))->getDQL()
        );

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m WHERE m.mime LIKE :mime ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderFromDto('m', new MediaQueryDto(type: 'image'))->getDQL()
        );

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m WHERE m.extension IN(:extension) ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderFromDto('m', new MediaQueryDto(extension: 'jpg'))->getDQL()
        );

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m WHERE m.mime IN(:mime) ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderFromDto('m', new MediaQueryDto(mime: ['image/jpeg', 'image/png']))->getDQL()
        );
    }

    public function testCreateQueryBuilderWithOrderBy(): void
    {
        $repository = $this->createRepository(TestMedia::class);

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m ORDER BY m.lastUploadedAt DESC, m.id DESC',
            $repository->createQueryBuilderWithOrderBy('m')->getDQL()
        );

        static::assertSame(
            'SELECT m FROM Siganushka\MediaBundle\Tests\Fixtures\TestMedia m ORDER BY m.lastUploadedAt ASC, m.id ASC',
            $repository->createQueryBuilderWithOrderBy('m', orderBy: \SortDirection::Ascending)->getDQL()
        );
    }

    /**
     * @param class-string<TestMedia> $entityClass
     */
    private function createRepository(string $entityClass): MediaRepository
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $entityManager->method('getClassMetadata')
            ->willReturn(new ClassMetadata($entityClass))
        ;

        $entityManager->method('createQueryBuilder')
            // Using willReturnCallback to create new instance
            ->willReturnCallback(static fn () => new QueryBuilder($entityManager))
        ;

        $managerRegistry = $this->createMock(ManagerRegistry::class);

        $managerRegistry->method('getManagerForClass')
            ->willReturn($entityManager)
        ;

        return new MediaRepository($managerRegistry, $entityClass);
    }
}
