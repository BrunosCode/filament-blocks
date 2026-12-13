<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;

class FaqItemData extends Data
{
    public function __construct(
        #[Max(100)]
        public string $question,
        public ?string $answer = null,
    ) {}
}
