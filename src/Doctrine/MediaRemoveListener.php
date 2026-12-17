<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Doctrine;

use Psr\Log\LoggerInterface;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\MediaBundle\Storage\StorageInterface;

class MediaRemoveListener
{
    public function __construct(
        private readonly StorageInterface $storage,
        private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(MediaInterface $entity): void
    {
        $url = $entity->getUrl();
        if (!\is_string($url)) {
            return;
        }

        try {
            $this->storage->delete($url);
        } catch (\Throwable $th) {
            $this->logger->error(\sprintf('Unable to delete media file "%s" (%s).', $url, $th->getMessage()));
        }
    }
}
