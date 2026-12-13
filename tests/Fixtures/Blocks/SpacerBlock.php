<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\BlockData;
use Spatie\LaravelData\Attributes\Validation\Between;

#[Block('spacer', label: 'Spaziatore')]
class SpacerBlock extends BlockData
{
    public function __construct(
        #[Between(1, 10)]
        public int $size = 2,
    ) {}
}
