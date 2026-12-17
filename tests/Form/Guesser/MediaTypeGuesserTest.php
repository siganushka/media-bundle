<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Form\Guesser;

use Siganushka\MediaBundle\Form\DataTransformer\MediaToReferenceTransformer;
use Siganushka\MediaBundle\Form\Guesser\MediaTypeGuesser;
use Siganushka\MediaBundle\Form\Type\MediaType;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;
use Siganushka\MediaBundle\Tests\Fixtures\TestMediaHolder;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Guess\Guess;
use Symfony\Component\Form\Guess\TypeGuess;
use Symfony\Component\Form\Test\TypeTestCase;

class MediaTypeGuesserTest extends TypeTestCase
{
    protected MediaTypeGuesser $guesser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guesser = new MediaTypeGuesser();
    }

    public function testGuessTypeWithMediaInterface(): void
    {
        $guess = $this->guesser->guessType(TestMediaHolder::class, 'media');

        static::assertInstanceOf(TypeGuess::class, $guess);
        static::assertSame(MediaType::class, $guess->getType());
        static::assertSame([], $guess->getOptions());
        static::assertSame(Guess::VERY_HIGH_CONFIDENCE, $guess->getConfidence());
    }

    public function testGuessTypeWithConcreteMedia(): void
    {
        $guess = $this->guesser->guessType(TestMediaHolder::class, 'concreteMedia');

        static::assertInstanceOf(TypeGuess::class, $guess);
        static::assertSame(MediaType::class, $guess->getType());
    }

    public function testGuessTypeWithNonMedia(): void
    {
        static::assertNull($this->guesser->guessType(TestMediaHolder::class, 'name'));
        static::assertNull($this->guesser->guessType(TestMediaHolder::class, 'createdAt'));
    }

    public function testGuessTypeWithMissingProperty(): void
    {
        static::assertNull($this->guesser->guessType(TestMediaHolder::class, 'missing'));
        static::assertNull($this->guesser->guessType('UnknownClass', 'missing'));
    }

    public function testOtherGuessesReturnNull(): void
    {
        static::assertNull($this->guesser->guessRequired(TestMediaHolder::class, 'media'));
        static::assertNull($this->guesser->guessMaxLength(TestMediaHolder::class, 'media'));
        static::assertNull($this->guesser->guessPattern(TestMediaHolder::class, 'media'));
    }

    public function testAddWithoutTypeGuessesMediaType(): void
    {
        $form = $this->factory
            ->createBuilder(FormType::class, new TestMediaHolder(), ['data_class' => TestMediaHolder::class])
            ->add('media')
            ->getForm()
        ;

        static::assertInstanceOf(MediaType::class, $form->get('media')->getConfig()->getType()->getInnerType());
    }

    protected function getTypes(): array
    {
        $transformer = $this->createMock(MediaToReferenceTransformer::class);
        $transformer->method('transform')->willReturnCallback(
            static fn (?TestMedia $media) => $media?->getHash()
        );
        $transformer->method('reverseTransform')->willReturnCallback(
            static fn (?string $hash) => null !== $hash && '' !== $hash ? (new TestMedia())->setHash($hash) : null
        );

        return [
            new MediaType($transformer),
        ];
    }

    protected function getTypeGuessers(): array
    {
        return [
            new MediaTypeGuesser(),
        ];
    }
}
