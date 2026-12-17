<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\EventListener;

use Psr\Log\LoggerInterface;
use Siganushka\MediaBundle\Event\MediaSaveEvent;
use Siganushka\MediaBundle\Utils\FileUtils;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(priority: 16)]
class MediaResizeListener
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(MediaSaveEvent $event): void
    {
        $rule = $event->getRule();
        if (!$rule->resizeToMaxWidth && !$rule->resizeToMaxHeight) {
            return;
        }

        try {
            $this->resize(
                $event->getFile(),
                $rule->resizeToMaxWidth,
                $rule->resizeToMaxHeight,
            );
        } catch (\Throwable $th) {
            $this->logger->error('Error on resize file.', [
                'msg' => $th->getMessage(),
            ]);
        }
    }

    private function resize(\SplFileInfo $file, ?int $maxWidth, ?int $maxHeight): void
    {
        $pathname = $file->getPathname();
        if (!is_file($pathname)) {
            throw new \RuntimeException('File not found.');
        }

        $imagick = new \Imagick($pathname);

        try {
            // [important] Multi-frame image leaves the iterator at the last frame, so the
            // metadata below is always read from the first frame.
            $imagick->setIteratorIndex(0);

            $orientation = $imagick->getImageOrientation();
            $needsOrient = !\in_array($orientation, [\Imagick::ORIENTATION_UNDEFINED, \Imagick::ORIENTATION_TOPLEFT], true);
            if ($needsOrient) {
                if ($imagick->getNumberImages() > 1) {
                    foreach ($imagick as $frame) {
                        $frame->autoOrient();
                    }

                    $imagick->setIteratorIndex(0);
                } else {
                    $imagick->autoOrient();
                }
            }

            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();

            $ratio = 1.0;
            if (null !== $maxWidth && $maxWidth > 0 && $width > $maxWidth) {
                $ratio = min($ratio, $maxWidth / $width);
            }
            if (null !== $maxHeight && $maxHeight > 0 && $height > $maxHeight) {
                $ratio = min($ratio, $maxHeight / $height);
            }

            if ($ratio >= 1.0 && !$needsOrient) {
                return;
            }

            $targetWidth = $ratio < 1.0 ? max(1, (int) round($width * $ratio)) : $width;
            $targetHeight = $ratio < 1.0 ? max(1, (int) round($height * $ratio)) : $height;

            $this->logger->info(\sprintf('Start resizing %s (%d*%d -> %d*%d).',
                $pathname,
                $width,
                $height,
                $targetWidth,
                $targetHeight,
            ));

            if ($imagick->getNumberImages() > 1) {
                $coalesced = $imagick->coalesceImages();
                try {
                    foreach ($coalesced as $frame) {
                        $frame->setImageCompressionQuality(85);
                        if ($ratio < 1.0) {
                            $frame->thumbnailImage($targetWidth, $targetHeight);
                            $frame->setImagePage($targetWidth, $targetHeight, 0, 0);
                        }
                    }

                    $deconstructed = $coalesced->deconstructImages();
                    try {
                        $deconstructed->writeImages($pathname, true);
                    } finally {
                        $deconstructed->clear();
                    }
                } finally {
                    $coalesced->clear();
                }
            } else {
                $imagick->setImageCompressionQuality(85);
                if ($ratio < 1.0) {
                    $imagick->thumbnailImage($targetWidth, $targetHeight);
                }
                $imagick->writeImage($pathname);
            }

            // [important] Clears file status cache
            clearstatcache(true, $pathname);

            [$newWidth, $newHeight] = FileUtils::getImageSize($file);
            $this->logger->info(\sprintf('Successfully resized %s (%d*%d -> %d*%d).',
                $pathname,
                $width,
                $height,
                $newWidth,
                $newHeight,
            ));
        } finally {
            $imagick->clear();
        }
    }
}
