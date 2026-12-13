<?php

use BrunosCode\FilamentBlocks\RelationManagers\BlocksRelationManager;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\EditPage;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Schemas\Components\Component;
use Livewire\Features\SupportTesting\Testable;

use function Pest\Livewire\livewire;

function blocksManager(Page $page): Testable
{
    return livewire(BlocksRelationManager::class, ['ownerRecord' => $page, 'pageClass' => EditPage::class]);
}

/**
 * The component of the open modal form at a state path relative to the form.
 */
function modalComponent(Testable $testable, string $statePath): ?Component
{
    $livewire = $testable->instance();
    $schema = $livewire->getSchema($livewire->getMountedActionSchemaName());

    return $schema->getComponentByStatePath($statePath, withHidden: true);
}

/**
 * @param  array<string, mixed>  $data
 * @param  array<string, array<string, mixed>>  $translations
 */
function makeBlock(Page $page, string $type, array $data, array $translations = []): Block
{
    /** @var Block $block */
    $block = $page->blocks()->make(['type' => $type]);
    $block->setBlockLocale('it');
    $block->data = $data;

    foreach ($translations as $locale => $values) {
        $block->putTranslation($locale, $values);
    }

    $block->save();

    return $block->refresh();
}
