<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Siganushka\MediaBundle\Doctrine\MediaRemoveListener;
use Siganushka\MediaBundle\Storage\StorageInterface;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;

class MediaRemoveListenerTest extends TestCase
{
    public function testIgnoreMediaWithoutUrl(): void
    {
        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(static::never())->method('delete');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::never())->method('error');

        $listener = new MediaRemoveListener($storage, $logger);
        $listener(new TestMedia());
    }

    public function testDeleteMediaFile(): void
    {
        $media = new TestMedia();
        $media->setUrl('http://localhost/foo/bar.jpg');

        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(static::once())
            ->method('delete')
            ->with('http://localhost/foo/bar.jpg')
        ;

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::never())->method('error');

        $listener = new MediaRemoveListener($storage, $logger);
        $listener($media);
    }

    public function testIgnoreStorageException(): void
    {
        $media = new TestMedia();
        $media->setUrl('http://localhost/foo/bar.jpg');

        $storage = $this->createMock(StorageInterface::class);
        $storage->expects(static::once())
            ->method('delete')
            ->willThrowException(new \RuntimeException('Unable to delete file.'))
        ;

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())
            ->method('error')
            ->with(static::stringContains('Unable to delete media file'))
        ;

        $listener = new MediaRemoveListener($storage, $logger);
        $listener($media);

        static::assertSame('http://localhost/foo/bar.jpg', $media->getUrl());
    }
}
