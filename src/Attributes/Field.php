<?php

namespace BrunosCode\FilamentBlocks\Attributes;

use Attribute;

/**
 * Settings of the Filament field generated for a block property. They change
 * only the form: validation stays in the laravel-data rules of the class.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Field
{
    /**
     * @param  string|null  $titleAttribute  For a #[FromRelation] key: the model attribute (or accessor) shown as the option label.
     */
    public function __construct(
        public readonly ?string $label = null,
        public readonly ?string $helperText = null,
        public readonly ?string $placeholder = null,
        public readonly ?string $titleAttribute = null,
    ) {}
}
