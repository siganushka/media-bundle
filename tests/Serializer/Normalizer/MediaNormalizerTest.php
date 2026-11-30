<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Serializer\Normalizer;

use PHPUnit\Framework\TestCase;
use Siganushka\MediaBundle\Model\MediaInterface;
use Siganushka\MediaBundle\Serializer\Normalizer\MediaNormalizer;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;

class MediaNormalizerTest extends TestCase
{
    protected MediaNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new MediaNormalizer(new ObjectNormalizer());
    }

    public function testNormalize(): void
    {
        $media = new TestMedia();
        $media->setHash('test_hash');
        $media->setUrl('http://localhost/foo/bar/baz.jpg');
        $media->setName('baz.jpg');
        $media->setExtension('jpg');
        $media->setMime('image/jpeg');
        $media->setBytes(1536);
        $media->setWidth(300);

        static::assertTrue($this->normalizer->supportsNormalization($media));
        static::assertSame('http://localhost/foo/bar/baz.jpg?hash=test_hash', $this->normalizer->normalize($media));
        static::assertSame([
            'hash' => 'test_hash',
            'url' => 'http://localhost/foo/bar/baz.jpg',
            'name' => 'baz.jpg',
            'extension' => 'jpg',
            'mime' => 'image/jpeg',
            'bytes' => 1536,
            'size' => '1.5 KB',
            'width' => 300,
            'height' => null,
            'lastUploadedAt' => null,
            'createdAt' => null,
        ], $this->normalizer->normalize($media, context: [
            MediaNormalizer::AS_REFERENCE => false,
        ]));
    }

    public function testSupportsNormalization(): void
    {
        static::assertFalse($this->normalizer->supportsNormalization(new \stdClass()));
        static::assertSame([MediaInterface::class => true], $this->normalizer->getSupportedTypes(null));
    }
}
