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

class MediaManagerTest extends TestCase
{
    public function testSaveWithStringRule(): void
    {
        $rule = new Rule('foo');
        $media = new TestMedia();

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

        static::assertSame($media, $manager->save('foo', './tests/Fixtures/php.jpg'));
    }

    public function testSaveWithRuleInstance(): void
    {
        $media = new TestMedia();

        $registry = $this->createMock(RuleRegistry::class);
        $registry->expects(static::never())->method('get');

        $repository = $this->createMock(MediaRepository::class);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(MediaSaveEvent::class, static function (MediaSaveEvent $event) use ($media): void {
            $event->setMedia($media);
        });

        $manager = new MediaManager($registry, $repository, $dispatcher);

        static::assertSame($media, $manager->save(new Rule('foo'), './tests/Fixtures/php.jpg'));
    }

    public function testSaveDispatchesRuleSpecificEvent(): void
    {
        $rule = new Rule('foo');
        $media = new TestMedia();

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

        static::assertSame($media, $manager->save($rule, './tests/Fixtures/php.jpg'));
        static::assertSame(['foo'], $invoked);
    }

    public function testSaveReturnsExistingMediaWhenHashMatched(): void
    {
        $media = new TestMedia();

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

        static::assertSame($media, $manager->save(new Rule('foo'), './tests/Fixtures/php.jpg'));
        static::assertInstanceOf(\DateTimeImmutable::class, $media->getLastUploadedAt());
        static::assertFalse($dispatched);
    }

    public function testSaveWithoutMediaException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to save file.');

        $manager = new MediaManager($this->createMock(RuleRegistry::class), $this->createMock(MediaRepository::class), new EventDispatcher());
        $manager->save(new Rule('foo'), './tests/Fixtures/php.jpg');
    }
}
