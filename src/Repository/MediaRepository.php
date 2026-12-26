<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Repository;

use Doctrine\ORM\QueryBuilder;
use Siganushka\GenericBundle\Repository\GenericEntityRepository;
use Siganushka\MediaBundle\Dto\MediaQueryDto;
use Siganushka\MediaBundle\Model\MediaInterface;

/**
 * @template T of MediaInterface = MediaInterface
 *
 * @extends GenericEntityRepository<T>
 */
class MediaRepository extends GenericEntityRepository
{
    /**
     * @return T|null
     */
    public function findOneByHash(string $hash): ?MediaInterface
    {
        return $this->findOneBy(compact('hash'));
    }

    #[\Override]
    public function createQueryBuilderWithQueryDto(string $alias, object $dto): QueryBuilder
    {
        \assert($dto instanceof MediaQueryDto);

        return parent::createQueryBuilderWithQueryDto($alias, $dto)
            ->orderBy(\sprintf('%s.uploadedAt', $alias), 'DESC')
            ->addOrderBy(\sprintf('%s.id', $alias), 'DESC')
        ;
    }

    /**
     * @deprecated since 1.4, use createQueryBuilderWithQueryDto() instead.
     */
    public function createQueryBuilderFromDto(string $alias, MediaQueryDto $dto): QueryBuilder
    {
        return $this->createQueryBuilderWithQueryDto($alias, $dto);
    }
}
