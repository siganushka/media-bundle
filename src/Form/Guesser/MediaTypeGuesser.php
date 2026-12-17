<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Form\Guesser;

use Siganushka\MediaBundle\Form\Type\MediaType;
use Siganushka\MediaBundle\Model\MediaInterface;
use Symfony\Component\Form\FormTypeGuesserInterface;
use Symfony\Component\Form\Guess\Guess;
use Symfony\Component\Form\Guess\TypeGuess;
use Symfony\Component\Form\Guess\ValueGuess;

class MediaTypeGuesser implements FormTypeGuesserInterface
{
    public function guessType(string $class, string $property): ?TypeGuess
    {
        if (!class_exists($class) || !property_exists($class, $property)) {
            return null;
        }

        $type = (new \ReflectionProperty($class, $property))->getType();
        if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        return is_a($type->getName(), MediaInterface::class, true)
            ? new TypeGuess(MediaType::class, [], Guess::VERY_HIGH_CONFIDENCE)
            : null;
    }

    public function guessRequired(string $class, string $property): ?ValueGuess
    {
        return null;
    }

    public function guessMaxLength(string $class, string $property): ?ValueGuess
    {
        return null;
    }

    public function guessPattern(string $class, string $property): ?ValueGuess
    {
        return null;
    }
}
