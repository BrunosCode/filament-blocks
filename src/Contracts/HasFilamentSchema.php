<?php

namespace BrunosCode\FilamentBlocks\Contracts;

use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use Filament\Schemas\Components\Component;

/**
 * Replaces the form generated for a block class. The BlockSchema gives the
 * generated pieces (fields, translation tabs, media) and the state paths, so
 * a custom form can reuse what fits.
 */
interface HasFilamentSchema
{
    /**
     * @return array<int, Component>
     */
    public static function filamentSchema(BlockSchema $schema): array;
}
