<?php

use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\Variant;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Product;
use Filament\Actions\Testing\TestAction;

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('fills the form with the stored values, without the fallback in the other locales', function () {
    $block = makeBlock($this->page, 'hero', ['title' => 'Ciao', 'link' => '/a', 'variant' => 'default']);

    blocksManager($this->page)
        ->mountAction(TestAction::make('edit')->table($block))
        ->assertSchemaStateSet([
            'data.link' => '/a',
            'data.variant' => Variant::Default,
            'translations.it.title' => 'Ciao',
            'translations.en.title' => null,
        ]);
});

it('saves the changes and clears a translated field emptied in the form', function () {
    $block = makeBlock($this->page, 'hero', ['title' => 'Ciao'], ['en' => ['title' => 'Hello']]);

    blocksManager($this->page)
        ->callAction(TestAction::make('edit')->table($block), data: [
            'data' => ['link' => '/b'],
            'translations' => ['it' => ['title' => 'Salve'], 'en' => ['title' => null]],
        ])
        ->assertHasNoActionErrors();

    $block->refresh();

    expect($block->dataFor('it')->title)->toBe('Salve')
        ->and($block->dataFor('it')->link)->toBe('/b')
        ->and($block->blockTranslationPayload('en'))->not->toHaveKey('title')
        ->and($block->dataFor('en')->title)->toBe('Salve');
});

it('keeps the order in which the related models are listed', function () {
    $first = Product::query()->create(['name' => 'Alfa', 'year' => 2020]);
    $second = Product::query()->create(['name' => 'Beta', 'year' => 2021]);
    $third = Product::query()->create(['name' => 'Gamma', 'year' => 2022]);
    $block = makeBlock($this->page, 'products', ['product_ids' => [$first->id, $second->id, $third->id]]);

    $manager = blocksManager($this->page)->mountAction(TestAction::make('edit')->table($block));

    $state = $manager->get('mountedActions.0.data.data.product_ids');
    expect(array_column(array_values($state), 'key'))->toBe([$first->id, $second->id, $third->id]);

    [$a, $b, $c] = array_keys($state);
    $manager
        ->set('mountedActions.0.data.data.product_ids', [$c => $state[$c], $a => $state[$a], $b => $state[$b]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($block->refresh()->data->product_ids)->toBe([$third->id, $first->id, $second->id]);
});

it('edits a table as rows of cells and stores plain lists', function () {
    $block = makeBlock($this->page, 'table', ['table' => ['headers' => ['A', 'B'], 'rows' => [['1', '2']]]]);

    $manager = blocksManager($this->page)->mountAction(TestAction::make('edit')->table($block));

    $rows = $manager->get('mountedActions.0.data.translations.it.table.rows');
    expect(array_map(fn (array $row): array => array_column(array_values($row['cells']), 'value'), array_values($rows)))->toBe([['1', '2']]);

    $manager->callMountedAction()->assertHasNoActionErrors();

    expect($block->refresh()->blockTranslationPayload('it')['table'])->toBe(['headers' => ['A', 'B'], 'rows' => [['1', '2']]]);
});

it('edits a list of Data objects with a repeater', function () {
    $block = makeBlock($this->page, 'faq', ['items' => [['question' => 'Perché?', 'answer' => 'Perché sì.']]]);

    $manager = blocksManager($this->page)->mountAction(TestAction::make('edit')->table($block));
    $items = $manager->get('mountedActions.0.data.translations.it.items');
    $key = array_key_first($items);

    $manager
        ->set("mountedActions.0.data.translations.it.items.{$key}.question", 'Come?')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($block->refresh()->blockTranslationPayload('it')['items'])->toBe([['question' => 'Come?', 'answer' => 'Perché sì.']]);
});

it('edits a block without translations', function () {
    $block = makeBlock($this->page, 'spacer', ['size' => 3]);

    blocksManager($this->page)
        ->mountAction(TestAction::make('edit')->table($block))
        ->assertSchemaStateSet(['data.size' => 3])
        ->set('mountedActions.0.data.data.size', '11')
        ->callMountedAction()
        ->assertHasActionErrors(['data.size' => 'between']);

    expect($block->refresh()->data->size)->toBe(3);
});

it('hides the edit action of a trashed block', function () {
    $block = makeBlock($this->page, 'spacer', ['size' => 3]);
    $block->delete();

    blocksManager($this->page)
        ->filterTable('trashed', false)
        ->assertActionHidden(TestAction::make('edit')->table($block));
});

it('fills the defaults of the class for a block saved without data', function () {
    $block = $this->page->blocks()->create(['type' => 'hero']);

    blocksManager($this->page)
        ->mountAction(TestAction::make('edit')->table($block))
        ->assertSchemaStateSet(['data.variant' => Variant::Accent, 'data.show_button' => false]);
});
