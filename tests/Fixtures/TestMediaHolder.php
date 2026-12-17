<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Fixtures;

use Siganushka\MediaBundle\Model\MediaInterface;

class TestMediaHolder
{
    public ?MediaInterface $media = null;

    public ?TestMedia $concreteMedia = null;

    public ?string $name = null;

    public ?\DateTimeImmutable $createdAt = null;
}
