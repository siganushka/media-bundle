<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Event;

use Siganushka\MediaBundle\Rule;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Contracts\EventDispatcher\Event;

class MediaEvent extends Event
{
    private readonly File $file;
    private readonly string $hash;

    public function __construct(private readonly Rule $rule, string|\SplFileInfo $file)
    {
        $this->file = self::getSymfonyFile($file);

        $fileHash = @md5_file($this->file->getPathname()) ?: throw new \RuntimeException('Unable to hash file.');

        // [important] The HASH is a snapshot of the source file, so in-place modifications
        // by listeners (resize, optimize) never change it. The same source file will
        // generate different HASH in different rules.
        $this->hash = md5(\sprintf('%s_%32s', $rule->alias, $fileHash));
    }

    public function getRule(): Rule
    {
        return $this->rule;
    }

    public function getFile(): File
    {
        return $this->file;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public static function getSymfonyFile(string|\SplFileInfo $file): File
    {
        if ($file instanceof File) {
            return $file;
        }

        return new File($file instanceof \SplFileInfo ? $file->getPathname() : $file);
    }

    public static function getName(string|Rule $rule): string
    {
        if ($rule instanceof Rule) {
            $rule = $rule->__toString();
        }

        return \sprintf('%s.%s', static::class, $rule);
    }
}
