<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Filament;

use BrunosCode\FilamentBlocks\Forms\Components\BlocksBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\CreatePageWithBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\EditPageWithBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;

class PageWithBuilderResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static ?string $slug = 'builder-pages';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required(),
            BlocksBuilder::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => CreatePageWithBuilder::route('/create'),
            'edit' => EditPageWithBuilder::route('/{record}/edit'),
        ];
    }
}
