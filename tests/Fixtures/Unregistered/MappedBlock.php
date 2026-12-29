<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Attributes\Validation\Max;

/**
 * Required fields that are given with a name and stored with another.
 */
#[Block('mapped')]
class MappedBlock extends TranslatableBlockData
{
    /**
     * @param  array<int, LinkData>  $links
     */
    public function __construct(
        #[Translatable, MapInputName('heading'), Max(10)]
        public string $title,
        #[MapInputName('tone'), MapOutputName('colour'), Max(10)]
        public string $color,
        #[DataCollectionOf(LinkData::class)]
        public array $links = [],
    ) {}

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['heading.max' => 'Titolo troppo lungo.'];
    }
}
