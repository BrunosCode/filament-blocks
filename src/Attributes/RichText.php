<?php

namespace BrunosCode\FilamentBlocks\Attributes;

use Attribute;
use BrunosCode\FilamentBlocks\Casts\SanitizedHtmlCast;
use Spatie\LaravelData\Attributes\GetsCast;
use Spatie\LaravelData\Casts\Cast;

/**
 * Edits a string property with a RichEditor, which stores HTML. The HTML is
 * sanitized whenever the block data is built, from the form or from code.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RichText implements GetsCast
{
    /**
     * @param  list<string>|null  $toolbarButtons  Null keeps the Filament default toolbar.
     */
    public function __construct(
        public readonly ?array $toolbarButtons = null,
    ) {}

    public function get(): Cast
    {
        return new SanitizedHtmlCast;
    }
}
