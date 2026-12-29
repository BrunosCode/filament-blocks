<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\BlockData;
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use Filament\Forms\Components\KeyValue;

#[Block('key-value')]
class KeyValueBlock extends BlockData implements HasFilamentSchema
{
    /**
     * @param  array<string, string>  $options
     */
    public function __construct(
        public array $options = [],
    ) {}

    public static function filamentSchema(BlockSchema $schema): array
    {
        return [KeyValue::make($schema->path('options'))];
    }
}
