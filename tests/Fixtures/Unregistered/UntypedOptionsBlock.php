<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\BlockData;

/**
 * Nothing in the class tells that the keys of the array matter.
 */
#[Block('untyped-options')]
class UntypedOptionsBlock extends BlockData
{
    public function __construct(
        public array $options = [],
    ) {}
}
