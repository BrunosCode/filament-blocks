<?php

namespace BrunosCode\FilamentBlocks\Tables\Columns;

use BrunosCode\Blocks\Attributes\Block as BlockAttribute;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockRegistry;
use Filament\Tables\Columns\TextColumn;

/**
 * The type of a block as a badge, with the label and icon of its #[Block]
 * attribute. An unregistered type shows its stored key.
 */
class BlockTypeColumn extends TextColumn
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->badge()
            ->color('gray')
            ->state(fn (Block $record): ?string => $record->blockType())
            ->formatStateUsing(fn (?string $state): string => self::metadata($state)->label ?? (string) $state)
            ->icon(fn (?string $state): ?string => self::metadata($state)?->icon);
    }

    public static function getDefaultName(): ?string
    {
        return 'type';
    }

    private static function metadata(?string $key): ?BlockAttribute
    {
        $registry = app(BlockRegistry::class);
        $class = $registry->classFor($key);

        return $class === null ? null : $registry->metadataFor($class);
    }
}
