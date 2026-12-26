<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\EventListener;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Siganushka\MediaBundle\Event\MediaSaveEvent;
use Siganushka\MediaBundle\EventListener\MediaResizeListener;
use Siganushka\MediaBundle\Rule;
use Siganushka\MediaBundle\Utils\FileUtils;

class MediaResizeListenerTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(\Imagick::class)) {
            static::markTestSkipped('Skip tests (Imagick not loaded).');
        }
    }

    public function testResizeImageToMaxWidth(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $origin = './tests/Fixtures/landscape.jpg';
        $target = \sprintf('%s/%s', sys_get_temp_dir(), pathinfo($origin, \PATHINFO_BASENAME));

        if (!copy($origin, $target)) {
            static::markTestSkipped('Skip tests (Fail to copy file).');
        }

        $file = new \SplFileInfo($target);
        $size = $file->getSize();

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(500, $width);
        static::assertSame(300, $height);

        $listener(new MediaSaveEvent(new Rule('foo'), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(500, $width);
        static::assertSame(300, $height);
        static::assertSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 500), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(500, $width);
        static::assertSame(300, $height);
        static::assertSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 250), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(250, $width);
        static::assertSame(150, $height);
        static::assertNotSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 50), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(50, $width);
        static::assertSame(30, $height);
        static::assertNotSame($size, $file->getSize());

        unlink($target);
    }

    public function testResizeImageToMaxHeight(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $origin = './tests/Fixtures/portrait.jpg';
        $target = \sprintf('%s/%s', sys_get_temp_dir(), pathinfo($origin, \PATHINFO_BASENAME));

        if (!copy($origin, $target)) {
            static::markTestSkipped('Skip tests (Fail to copy file).');
        }

        $file = new \SplFileInfo($target);
        $size = $file->getSize();

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(300, $width);
        static::assertSame(500, $height);

        $listener(new MediaSaveEvent(new Rule('foo'), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(300, $width);
        static::assertSame(500, $height);
        static::assertSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxHeight: 500), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(300, $width);
        static::assertSame(500, $height);
        static::assertSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxHeight: 250), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(150, $width);
        static::assertSame(250, $height);
        static::assertNotSame($size, $file->getSize());

        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxHeight: 50), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(30, $width);
        static::assertSame(50, $height);
        static::assertNotSame($size, $file->getSize());

        unlink($target);
    }

    public function testResizeBothWidthAndHeightInSinglePass(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $origin = './tests/Fixtures/portrait.jpg';
        $target = \sprintf('%s/media_resize_both_%s.jpg', sys_get_temp_dir(), uniqid());
        copy($origin, $target);

        $file = new \SplFileInfo($target);
        // portrait.jpg is 300x500; with maxWidth=200 and maxHeight=250, ratio is min(200/300, 250/500) = 0.5 -> 150x250
        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 200, resizeToMaxHeight: 250), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(150, $width);
        static::assertSame(250, $height);

        unlink($target);
    }

    public function testAutoOrientBeforeResizing(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $target = \sprintf('%s/media_resize_orient_%s.jpg', sys_get_temp_dir(), uniqid());
        $imagick = new \Imagick('./tests/Fixtures/landscape.jpg');
        // landscape.jpg is 500x300; attach EXIF Orientation=6 (90° CW) so visual size is 300x500
        $exif = "Exif\0\0".pack('a2vV', 'II', 42, 8).pack('v', 1).pack('vvVV', 0x0112, 3, 1, \Imagick::ORIENTATION_RIGHTTOP).pack('V', 0);
        $imagick->setImageProfile('exif', $exif);
        $imagick->setImageOrientation(\Imagick::ORIENTATION_RIGHTTOP);
        $imagick->writeImage($target);
        $imagick->clear();

        $file = new \SplFileInfo($target);
        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxHeight: 250), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(150, $width);
        static::assertSame(250, $height);

        $result = new \Imagick($target);
        static::assertContains($result->getImageOrientation(), [\Imagick::ORIENTATION_TOPLEFT, \Imagick::ORIENTATION_UNDEFINED]);
        $result->clear();

        unlink($target);
    }

    public function testResizeAnimatedGifPreservesFrames(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $target = \sprintf('%s/media_resize_anim_%s.gif', sys_get_temp_dir(), uniqid());

        $anim = new \Imagick();
        $anim->setFormat('gif');
        for ($i = 0; $i < 2; ++$i) {
            $frame = new \Imagick();
            $frame->newImage(200, 100, new \ImagickPixel(0 === $i ? 'red' : 'blue'), 'gif');
            $frame->setImageDelay(10);
            $anim->addImage($frame);
            $frame->clear();
        }
        $anim->writeImages($target, true);
        $anim->clear();

        $file = new \SplFileInfo($target);
        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 100), $file));

        $result = new \Imagick($target);
        static::assertSame(2, $result->getNumberImages());
        static::assertSame(100, $result->getImageWidth());
        static::assertSame(50, $result->getImageHeight());
        $result->clear();

        unlink($target);
    }

    public function testResizeAnimatedGifByFirstFrameSize(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $target = \sprintf('%s/media_resize_anim_frames_%s.gif', sys_get_temp_dir(), uniqid());

        $anim = new \Imagick();
        $anim->setFormat('gif');
        foreach ([[200, 100, 'red'], [120, 120, 'blue']] as [$width, $height, $color]) {
            $frame = new \Imagick();
            $frame->newImage($width, $height, new \ImagickPixel($color), 'gif');
            $anim->addImage($frame);
            $frame->clear();
        }
        $anim->writeImages($target, true);
        $anim->clear();

        $file = new \SplFileInfo($target);
        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 100), $file));

        $result = new \Imagick($target);
        static::assertSame(2, $result->getNumberImages());

        // The ratio is calculated from the first frame (200x100), so the result is 100x50.
        $result->setIteratorIndex(0);
        static::assertSame(100, $result->getImageWidth());
        static::assertSame(50, $result->getImageHeight());
        $result->clear();

        unlink($target);
    }

    public function testAutoOrientEvenWhenDimensionsWithinBounds(): void
    {
        $listener = new MediaResizeListener(new NullLogger());

        $target = \sprintf('%s/media_resize_orient_only_%s.jpg', sys_get_temp_dir(), uniqid());
        $imagick = new \Imagick('./tests/Fixtures/landscape.jpg');
        $exif = "Exif\0\0".pack('a2vV', 'II', 42, 8).pack('v', 1).pack('vvVV', 0x0112, 3, 1, \Imagick::ORIENTATION_RIGHTTOP).pack('V', 0);
        $imagick->setImageProfile('exif', $exif);
        $imagick->setImageOrientation(\Imagick::ORIENTATION_RIGHTTOP);
        $imagick->writeImage($target);
        $imagick->clear();

        $file = new \SplFileInfo($target);
        $listener(new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 1000, resizeToMaxHeight: 1000), $file));

        [$width, $height] = FileUtils::getImageSize($file);
        static::assertSame(300, $width);
        static::assertSame(500, $height);

        unlink($target);
    }

    public function testLogErrorWhenResizeFails(): void
    {
        $target = \sprintf('%s/media_resize_fail_%s.txt', sys_get_temp_dir(), uniqid());
        file_put_contents($target, 'not an image');

        $event = new MediaSaveEvent(new Rule('foo', resizeToMaxWidth: 200), $target);
        unlink($target);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())
            ->method('error')
            ->with('Error on resize file.', static::isType('array'))
        ;

        $listener = new MediaResizeListener($logger);
        $listener($event);
    }
}
