<?php

namespace BrunosCode\FilamentBlocks\Attributes;

use Attribute;

/**
 * Adds an upload for a spatie/laravel-medialibrary collection of the block
 * model to the form of the block. The file belongs to the block model, not to
 * its data. Requires filament/spatie-laravel-media-library-plugin.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class Media
{
    /**
     * @param  list<string>  $acceptedFileTypes
     * @param  int|null  $maxSize  In kilobytes.
     */
    public function __construct(
        public readonly string $collection,
        public readonly ?string $label = null,
        public readonly ?string $helperText = null,
        public readonly bool $image = true,
        public readonly array $acceptedFileTypes = [],
        public readonly ?int $maxSize = null,
        public readonly bool $imageEditor = false,
        public readonly bool $multiple = false,
        public readonly bool $collapsed = true,
    ) {}
}
