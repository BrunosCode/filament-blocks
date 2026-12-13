<?php

namespace BrunosCode\FilamentBlocks\Contracts;

use Filament\Schemas\Components\Component;

/**
 * Adjusts the generated field of a property without replacing the whole form.
 * Called once per field and, for #[Translatable] properties, once per locale.
 */
interface ConfiguresFilamentFields
{
    public static function configureFilamentField(string $property, Component $component, ?string $locale): Component;
}
