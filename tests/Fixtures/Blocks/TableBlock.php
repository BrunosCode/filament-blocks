<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;

#[Block('table', label: 'Tabella', icon: 'heroicon-o-table-cells')]
class TableBlock extends TranslatableBlockData
{
    public function __construct(
        #[Translatable]
        public ?string $title = null,
        #[Translatable]
        public ?TableData $table = null,
    ) {}
}
