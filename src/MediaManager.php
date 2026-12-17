<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle;

use Siganushka\MediaBundle\Event\MediaSaveEvent;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\MediaBundle\Repository\MediaRepository;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class MediaManager implements MediaManagerInterface
{
    public function __construct(
        private readonly RuleRegistry $ruleRegistry,
        private readonly MediaRepository $repository,
        private readonly EventDispatcherInterface $eventDispatcher)
    {
    }

    public function save(string|Rule $rule, string|\SplFileInfo $file): MediaInterface
    {
        if (\is_string($rule)) {
            $rule = $this->ruleRegistry->get($rule);
        }

        $file = MediaSaveEvent::getSymfonyFile($file);

        try {
            $event = new MediaSaveEvent($rule, $file);

            $media = $this->repository->findOneByHash($event->getHash());
            if ($media) {
                return $media->setLastUploadedAt(new \DateTimeImmutable());
            }

            $this->eventDispatcher->dispatch($event);
            $this->eventDispatcher->dispatch($event, $event::getName($rule));

            return $event->getMedia() ?? throw new \RuntimeException('Unable to save file.');
        } finally {
            if ($file->isFile()) {
                (new Filesystem())->remove($file->getPathname());
            }
        }
    }
}
