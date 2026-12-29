<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use Spatie\LaravelData\Attributes\DataCollectionOf;

#[Block('required')]
class RequiredBlock extends TranslatableBlockData
{
    /**
     * @param  array<int, LinkData>  $links
     */
    public function __construct(
        #[Translatable]
        public string $title,
        #[Translatable]
        public LinkData $main,
        #[Translatable, DataCollectionOf(LinkData::class)]
        public array $links = [],
        public ?LinkData $extra = null,
    ) {}
}
