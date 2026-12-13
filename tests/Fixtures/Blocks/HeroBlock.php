<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Attributes\Field;
use BrunosCode\FilamentBlocks\Attributes\Media;
use BrunosCode\FilamentBlocks\Attributes\RichText;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;

#[Block('hero', label: 'Hero', icon: 'heroicon-o-photo')]
#[Media('image', label: 'Immagine', acceptedFileTypes: ['image/jpeg', 'image/png'], maxSize: 5120)]
class HeroBlock extends TranslatableBlockData
{
    public function __construct(
        #[Translatable, Max(255), Field(label: 'Titolo', helperText: 'Il titolo grande')]
        public ?string $title = null,
        #[Translatable, RichText(['bold', 'italic'])]
        public ?string $description = null,
        #[Regex('~^(/|https?://)~i')]
        public ?string $link = null,
        public Variant $variant = Variant::Accent,
        #[In(['left', 'center'])]
        public ?string $align = null,
        public bool $show_button = false,
        public ?int $columns = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['link.regex' => 'Usa un percorso o un indirizzo http.'];
    }
}
