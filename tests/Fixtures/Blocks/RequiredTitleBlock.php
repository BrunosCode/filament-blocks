<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Contracts\ConfiguresFilamentFields;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;

#[Block('notice', label: 'Avviso')]
class RequiredTitleBlock extends TranslatableBlockData implements ConfiguresFilamentFields
{
    public function __construct(
        #[Translatable]
        public ?string $title = null,
    ) {}

    public static function configureFilamentField(string $property, Component $component, ?string $locale): Component
    {
        if ($property === 'title' && $component instanceof Field) {
            $component->required($locale === Locales::fallback());
        }

        return $component;
    }
}
