<?php

namespace BrunosCode\FilamentBlocks\Exceptions;

use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use LogicException;

final class UnsupportedBlockField extends LogicException
{
    public const string KEYED_ARRAY = 'array with string keys';

    public static function make(string $class, string $property, string $type): self
    {
        return new self(sprintf(
            'Cannot generate a Filament field for %s::$%s of type %s. Implement %s on the block class to write its form.',
            $class,
            $property,
            $type,
            HasFilamentSchema::class,
        ));
    }
}
