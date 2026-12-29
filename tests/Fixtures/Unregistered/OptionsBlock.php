<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\BlockData;

#[Block('options')]
class OptionsBlock extends BlockData
{
    /**
     * @param  array<string, string>  $options
     */
    public function __construct(
        public array $options = [],
    ) {}
}
