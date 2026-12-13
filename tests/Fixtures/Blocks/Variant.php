<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks;

use Filament\Support\Contracts\HasLabel;

enum Variant: string implements HasLabel
{
    case Default = 'default';
    case Accent = 'accent';

    public function getLabel(): string
    {
        return match ($this) {
            self::Default => 'Predefinito',
            self::Accent => 'Accento',
        };
    }
}
