<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use Spatie\LaravelData\Attributes\DataCollectionOf;

#[Block('faq', label: 'FAQ')]
class FaqBlock extends TranslatableBlockData
{
    /**
     * @param  list<FaqItemData>  $items
     */
    public function __construct(
        #[Translatable, DataCollectionOf(FaqItemData::class)]
        public array $items = [],
    ) {}
}
