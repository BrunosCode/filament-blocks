<?php

use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\HeroBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\Variant;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('creates a block of the chosen type with its shared and translated fields', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: [
            'data' => ['link' => '/contatti', 'variant' => 'default', 'show_button' => true, 'columns' => '3'],
            'translations' => [
                'it' => ['title' => 'Benvenuti', 'description' => '<p>Ciao</p>'],
                'en' => ['title' => 'Welcome'],
            ],
        ])
        ->assertHasNoActionErrors();

    $block = Block::query()->sole();

    expect($block->blockType())->toBe('hero')
        ->and($block->blockable->is($this->page))->toBeTrue()
        ->and($block->dataFor('it'))->toBeInstanceOf(HeroBlock::class)
        ->and($block->dataFor('it')->title)->toBe('Benvenuti')
        ->and($block->dataFor('it')->variant)->toBe(Variant::Default)
        ->and($block->dataFor('it')->columns)->toBe(3)
        ->and($block->dataFor('it')->show_button)->toBeTrue()
        ->and($block->dataFor('en')->title)->toBe('Welcome')
        ->and($block->dataFor('en')->description)->toBe('<p>Ciao</p>');
});

it('offers one create action per registered type, with the label and icon of the block', function () {
    blocksManager($this->page)
        ->assertActionExists(TestAction::make('create_hero')->table())
        ->assertActionHasLabel(TestAction::make('create_hero')->table(), 'Hero')
        ->assertActionHasIcon(TestAction::make('create_hero')->table(), 'heroicon-o-photo')
        ->assertActionExists(TestAction::make('create_spacer')->table());
});

it('appends a new block after the existing ones', function () {
    $manager = blocksManager($this->page);

    $manager->callAction(TestAction::make('create_spacer')->table(), data: ['data' => ['size' => 4]]);
    $manager->callAction(TestAction::make('create_spacer')->table(), data: ['data' => ['size' => 5]]);

    expect($this->page->blocks()->pluck('sort_order')->all())->toBe([1, 2]);
});

it('stores no row for a locale left empty', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: [
            'translations' => ['it' => ['title' => 'Solo italiano']],
        ])
        ->assertHasNoActionErrors();

    expect(Block::query()->sole()->blockTranslations()->pluck('locale')->all())->toBe(['it']);
});

it('validates the fields with the laravel-data rules of the block', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: [
            'data' => ['link' => 'javascript:alert(1)'],
            'translations' => ['en' => ['title' => str_repeat('a', 256)]],
        ])
        ->assertHasActionErrors(['data.link' => 'regex', 'translations.en.title' => 'max']);

    expect(Block::query()->count())->toBe(0);
});

it('uses the validation messages of the block class', function () {
    $manager = blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: ['data' => ['link' => 'ftp://x']]);

    expect($manager->errors()->get('mountedActions.0.data.data.link'))->toBe(['Usa un percorso o un indirizzo http.']);
});

it('reports the errors found by laravel-data on save on the field of the locale', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_table')->table(), data: [
            'translations' => ['en' => ['table' => ['headers' => [], 'rows' => [['cells' => [['value' => 'a']]]]]]],
        ])
        ->assertHasActionErrors(['translations.en.table.headers']);

    expect(Block::query()->count())->toBe(0);
});

it('lets the block class adjust a generated field', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_notice')->table(), data: [
            'translations' => ['en' => ['title' => 'Only English']],
        ])
        ->assertHasActionErrors(['translations.it.title' => 'required'])
        ->assertHasNoActionErrors(['translations.en.title']);
});

it('stores the file of a #[Media] collection on the block', function () {
    Storage::fake('public');

    blocksManager($this->page)
        ->callAction(TestAction::make('create_hero')->table(), data: [
            'translations' => ['it' => ['title' => 'Con immagine']],
            'media' => ['image' => [UploadedFile::fake()->image('hero.jpg')]],
        ])
        ->assertHasNoActionErrors();

    expect(Block::query()->sole()->getFirstMedia('image'))->not->toBeNull();
});

it('lists the block types by label', function () {
    $group = blocksManager($this->page)->instance()->getTable()->getHeaderActions()[0];

    expect(array_map(fn ($action) => $action->getLabel(), array_values($group->getActions())))
        ->toBe(['Avviso', 'FAQ', 'Hero', 'Personalizzato', 'Prodotti', 'Spaziatore', 'Tabella']);
});
