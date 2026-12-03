<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle;

use Siganushka\MediaBundle\Event\MediaSaveEvent;
use Siganushka\MediaBundle\Model\MediaInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class MediaManager implements MediaManagerInterface
{
    public function __construct(
        private readonly RuleRegistry $ruleRegistry,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function save(string|Rule $rule, string|\SplFileInfo $file): MediaInterface
    {
        if (\is_string($rule)) {
            $rule = $this->ruleRegistry->get($rule);
        }

        $event = new MediaSaveEvent($rule, $file);
        $this->eventDispatcher->dispatch($event);
        $this->eventDispatcher->dispatch($event, $event::getName($rule));

        return $event->getMedia() ?? throw new \RuntimeException('Unable to save file.');
    }
}
