<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;

class LinkData extends Data
{
    public function __construct(
        #[MapInputName('href'), Max(10)]
        public string $url,
        public ?string $text = null,
    ) {}
}
