<?php

namespace BrunosCode\FilamentBlocks\Attributes;

use Attribute;

/**
 * Edits a string property with a RichEditor, which stores HTML.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RichText
{
    /**
     * @param  list<string>|null  $toolbarButtons  Null keeps the Filament default toolbar.
     */
    public function __construct(
        public readonly ?array $toolbarButtons = null,
    ) {}
}
