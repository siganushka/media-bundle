<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests;

use PHPUnit\Framework\TestCase;
use Siganushka\MediaBundle\Event\MediaSaveEvent;
use Siganushka\MediaBundle\MediaManager;
use Siganushka\MediaBundle\Repository\MediaRepository;
use Siganushka\MediaBundle\Rule;
use Siganushka\MediaBundle\RuleRegistry;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;

class MediaManagerTest extends TestCase
{
    public function testSaveWithStringRule(): void
    {
        $rule = new Rule('foo');
        $media = new TestMedia();
        $file = $this->createFile();

        $registry = $this->createMock(RuleRegistry::class);
        $registry->expects(static::once())
            ->method('get')
            ->with('foo')
            ->willReturn($rule)
        ;

        $repository = $this->createMock(MediaRepository::class);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (MediaSaveEvent $event) use ($media): void {
            $event->setMedia($media);
        });

        $manager = new MediaManager($registry, $repository, $dispatcher);

        static::assertSame($media, $manager->save('foo', $file));
        static::assertFileDoesNotExist($file);
    }

    public function testSaveWithRuleInstance(): void
    {
        $media = new TestMedia();
        $file = $this->createFile();

        $registry = $this->createMock(RuleRegistry::class);
        $registry->expects(static::never())->method('get');

        $repository = $this->createMock(MediaRepository::class);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (MediaSaveEvent $event) use ($media): void {
            $event->setMedia($media);
        });

        $manager = new MediaManager($registry, $repository, $dispatcher);

        static::assertSame($media, $manager->save(new Rule('foo'), $file));
        static::assertFileDoesNotExist($file);
    }

    public function testSaveDispatchesRuleSpecificEvent(): void
    {
        $rule = new Rule('foo');
        $media = new TestMedia();
        $file = $this->createFile();

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (MediaSaveEvent $event) use ($media): void {
            $event->setMedia($media);
        });

        $invoked = [];
        $dispatcher->addListener(MediaSaveEvent::getName($rule), static function (MediaSaveEvent $event) use (&$invoked, $media): void {
            static::assertSame($media, $event->getMedia());
            $invoked[] = 'foo';
        });
        $dispatcher->addListener(MediaSaveEvent::getName(new Rule('bar')), static function (MediaSaveEvent $event) use (&$invoked): void {
            $invoked[] = 'bar';
        });

        $manager = new MediaManager($this->createMock(RuleRegistry::class), $this->createMock(MediaRepository::class), $dispatcher);

        static::assertSame($media, $manager->save($rule, $file));
        static::assertSame(['foo'], $invoked);
        static::assertFileDoesNotExist($file);
    }

    public function testSaveReturnsExistingMediaWhenHashMatched(): void
    {
        $media = new TestMedia();
        $file = $this->createFile();

        $repository = $this->createMock(MediaRepository::class);
        $repository->expects(static::once())
            ->method('findOneByHash')
            ->willReturn($media)
        ;

        $dispatched = false;
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (MediaSaveEvent $event) use (&$dispatched): void {
            $dispatched = true;
        });

        $manager = new MediaManager($this->createMock(RuleRegistry::class), $repository, $dispatcher);

        static::assertSame($media, $manager->save(new Rule('foo'), $file));
        static::assertInstanceOf(\DateTimeImmutable::class, $media->getLastUploadedAt());
        static::assertFalse($dispatched);
        static::assertFileDoesNotExist($file);
    }

    public function testSaveWithoutMediaException(): void
    {
        $file = $this->createFile();

        try {
            $manager = new MediaManager($this->createMock(RuleRegistry::class), $this->createMock(MediaRepository::class), new EventDispatcher());
            $manager->save(new Rule('foo'), $file);

            static::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $th) {
            static::assertSame('Unable to save file.', $th->getMessage());
        }

        static::assertFileDoesNotExist($file);
    }

    public function testSaveRemovesFileWhenListenerThrows(): void
    {
        $file = $this->createFile();

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (): void {
            throw new \RuntimeException('Unable to store file.');
        });

        try {
            $manager = new MediaManager($this->createMock(RuleRegistry::class), $this->createMock(MediaRepository::class), $dispatcher);
            $manager->save(new Rule('foo'), $file);

            static::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $th) {
            static::assertSame('Unable to store file.', $th->getMessage());
        }

        static::assertFileDoesNotExist($file);
    }

    private function createFile(): string
    {
        $file = \sprintf('%s/media_manager_%s.jpg', sys_get_temp_dir(), uniqid());
        copy('./tests/Fixtures/php.jpg', $file);

        return $file;
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\sprintf('%s/media_manager_*', sys_get_temp_dir()));
    }
}
