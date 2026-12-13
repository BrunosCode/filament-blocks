<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use Spatie\LaravelData\Data;

class TableData extends Data
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    public function __construct(
        public array $headers = [],
        public array $rows = [],
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'headers.*' => ['string', 'max:20'],
            'rows.*' => ['array'],
            'rows.*.*' => ['nullable', 'string', 'max:20'],
        ];
    }
}
