<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\BlockData;
use DateTimeImmutable;

#[Block('date')]
class DateBlock extends BlockData
{
    public function __construct(
        public ?DateTimeImmutable $when = null,
    ) {}
}
