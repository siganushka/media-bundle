<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Storage;

use Siganushka\MediaBundle\Event\MediaEvent;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\UrlHelper;

class LocalStorage extends AbstractStorage
{
    public function __construct(private readonly UrlHelper $urlHelper, private readonly string $storageDir, array $options = [])
    {
        parent::__construct($options[self::PREFIX_DIR] ?? 'uploads');
    }

    public function doSave(string|\SplFileInfo $originFile, string $targetFile): string
    {
        $file = MediaEvent::getSymfonyFile($originFile);

        $filename = Path::join($this->storageDir, $targetFile);
        if (!Path::isBasePath($this->storageDir, $filename)) {
            throw new \RuntimeException(\sprintf('Unable to save file "%s" outside storage directory.', $targetFile));
        }

        $pathinfo = pathinfo($filename);

        $file->move($pathinfo['dirname'] ?? '', $pathinfo['basename']);

        return $this->buildUrl($targetFile);
    }

    public function doDelete(string $path): void
    {
        $file = Path::join($this->storageDir, $path);
        if (!Path::isBasePath($this->storageDir, $file)) {
            throw new \RuntimeException(\sprintf('Unable to delete file "%s" outside storage directory.', $path));
        }

        if (is_file($file) && !is_dir($file) && !is_link($file)) {
            (new Filesystem())->remove($file);
        }
    }

    public function buildUrl(string $path): string
    {
        return $this->urlHelper->getAbsoluteUrl($path);
    }
}
