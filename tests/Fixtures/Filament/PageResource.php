<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Filament;

use BrunosCode\FilamentBlocks\RelationManagers\BlocksRelationManager;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\EditPage;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;

class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([TextInput::make('title')]);
    }

    public static function getRelations(): array
    {
        return [BlocksRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['edit' => EditPage::route('/{record}/edit')];
    }
}
