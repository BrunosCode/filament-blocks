<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages;

use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\PageWithBuilderResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePageWithBuilder extends CreateRecord
{
    protected static string $resource = PageWithBuilderResource::class;
}
