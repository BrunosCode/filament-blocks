<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages;

use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\PageWithBuilderResource;
use Filament\Resources\Pages\EditRecord;

class EditPageWithBuilder extends EditRecord
{
    protected static string $resource = PageWithBuilderResource::class;
}
