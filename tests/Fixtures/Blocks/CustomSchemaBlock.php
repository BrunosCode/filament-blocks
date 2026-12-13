<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use Filament\Forms\Components\Textarea;

#[Block('custom', label: 'Personalizzato')]
class CustomSchemaBlock extends TranslatableBlockData implements HasFilamentSchema
{
    public function __construct(
        #[Translatable]
        public ?string $quote = null,
        public ?string $author = null,
    ) {}

    public static function filamentSchema(BlockSchema $schema): array
    {
        return [
            $schema->field('author'),
            $schema->translations(fn (string $locale): array => [
                Textarea::make($schema->path('quote', $locale))->label('Citazione'),
            ]),
        ];
    }
}
