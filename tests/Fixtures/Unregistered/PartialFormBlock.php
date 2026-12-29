<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;

/**
 * A form that shows only the title: the other fields are written by code.
 */
#[Block('partial')]
class PartialFormBlock extends TranslatableBlockData implements HasFilamentSchema
{
    public function __construct(
        #[Translatable]
        public ?string $title,
        #[Translatable]
        public string $note,
        public string $code,
    ) {}

    public static function filamentSchema(BlockSchema $schema): array
    {
        return [
            $schema->translations(fn (string $locale): array => [$schema->field('title', $locale)]),
        ];
    }
}
