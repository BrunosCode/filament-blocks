<?php

use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\FilamentBlocks\Exceptions\UnsupportedBlockField;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use BrunosCode\FilamentBlocks\State\BlockFormState;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\KeyValueBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\MappedBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\OptionsBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\PartialFormBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\RequiredBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\UntypedOptionsBlock;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    app(BlockRegistry::class)->register(
        KeyValueBlock::class,
        MappedBlock::class,
        PartialFormBlock::class,
        RequiredBlock::class,
        UntypedOptionsBlock::class,
    );
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('keeps the values of the fields that the form does not show', function () {
    $block = makeBlock($this->page, 'partial', ['title' => 'Ciao', 'note' => 'Nota', 'code' => 'A1'], ['en' => ['title' => 'Hello', 'note' => 'Note']]);

    blocksManager($this->page)
        ->callAction(TestAction::make('edit')->table($block), data: [
            'translations' => ['it' => ['title' => null], 'en' => ['title' => 'Hi']],
        ])
        ->assertHasNoActionErrors();

    $block->refresh();

    expect($block->blockTranslationPayload('it'))->toBe(['note' => 'Nota'])
        ->and($block->blockTranslationPayload('en'))->toEqual(['title' => 'Hi', 'note' => 'Note'])
        ->and($block->dataFor('it')->code)->toBe('A1');
});

it('requires a translated field only in the fallback locale', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_required')->table(), data: ['translations' => ['en' => ['title' => 'Hello']]])
        ->assertHasActionErrors(['translations.it.title' => 'required', 'translations.it.main.url' => 'required'])
        ->assertHasNoActionErrors(['translations.en.title', 'translations.en.main.url', 'data.extra.url']);

    blocksManager($this->page)
        ->callAction(TestAction::make('create_required')->table(), data: [
            'translations' => [
                'it' => ['title' => 'Ciao', 'main' => ['url' => '/a'], 'links' => [['url' => '/b']]],
                'en' => ['main' => ['text' => null]],
            ],
        ])
        ->assertHasNoActionErrors();

    $block = Block::query()->sole();

    expect($block->blockTranslations()->pluck('locale')->all())->toBe(['it'])
        ->and($block->dataFor('en')->title)->toBe('Ciao')
        ->and($block->dataFor('en')->extra)->toBeNull();
});

it('falls back for a list or a section left empty in a locale', function () {
    $block = makeBlock($this->page, 'required', [
        'title' => 'Ciao', 'main' => ['url' => '/a'], 'links' => [['url' => '/b']],
    ], ['en' => ['title' => 'Hello']]);

    blocksManager($this->page)
        ->callAction(TestAction::make('edit')->table($block), data: ['translations' => ['en' => ['title' => 'Hi']]])
        ->assertHasNoActionErrors();

    $english = $block->refresh()->dataFor('en');

    expect($english->title)->toBe('Hi')
        ->and($english->main->url)->toBe('/a')
        ->and($english->links)->toHaveCount(1);
});

it('validates a section filled only in part', function () {
    blocksManager($this->page)
        ->callAction(TestAction::make('create_required')->table(), data: [
            'data' => ['extra' => ['text' => 'Altro']],
            'translations' => [
                'it' => ['title' => 'Ciao', 'main' => ['url' => '/a']],
                'en' => ['main' => ['text' => 'Home']],
            ],
        ])
        ->assertHasActionErrors(['data.extra.url', 'translations.en.main.url']);
});

it('saves the fields that are given and stored with different names', function () {
    $data = [
        'data' => ['colour' => 'rosso', 'links' => [['url' => '/a']]],
        'translations' => ['it' => ['title' => 'Ciao'], 'en' => ['title' => 'Hello']],
    ];

    blocksManager($this->page)
        ->callAction(TestAction::make('create_mapped')->table(), data: $data)
        ->assertHasNoActionErrors();

    $block = Block::query()->sole();

    expect($block->dataFor('en')->title)->toBe('Hello')
        ->and($block->dataFor('en')->color)->toBe('rosso')
        ->and($block->dataFor('en')->links[0]->url)->toBe('/a');

    blocksManager($this->page)
        ->callAction(TestAction::make('edit')->table($block), data: ['translations' => ['it' => ['title' => 'Salve']]])
        ->assertHasNoActionErrors();

    expect($block->refresh()->dataFor('it')->title)->toBe('Salve');
});

it('shows the errors of mapped fields on their field', function () {
    $manager = blocksManager($this->page)
        ->callAction(TestAction::make('create_mapped')->table(), data: [
            'translations' => ['it' => ['title' => 'Un titolo lungo']],
        ])
        ->assertHasActionErrors(['data.colour' => 'required', 'translations.it.title' => 'max']);

    expect($manager->errors()->get('mountedActions.0.data.translations.it.title'))->toBe(['Titolo troppo lungo.']);

    $state = [
        'data' => ['colour' => 'un colore lungo', 'links' => [['url' => 'un indirizzo lungo']]],
        'translations' => ['it' => ['title' => 'Un titolo lungo']],
    ];

    expect(fn () => BlockFormState::apply($this->page->blocks()->make(['type' => 'mapped']), $state, 'form'))
        ->toThrow(function (ValidationException $exception) {
            expect(array_keys($exception->errors()))
                ->toEqualCanonicalizing(['form.translations.it.title', 'form.data.colour', 'form.data.links.0.url']);
        });
});

it('refuses to generate a field for an array with keys', function () {
    BlockSchema::for(OptionsBlock::class)->components();
})->throws(UnsupportedBlockField::class, 'array with string keys');

it('refuses to open the generated form on a stored array with keys', function () {
    BlockFormState::fromRecord(makeBlock($this->page, 'untyped-options', ['options' => ['a' => 'x']]));
})->throws(UnsupportedBlockField::class, 'array with string keys');

it('keeps the keys of an array edited with a custom field', function () {
    $block = makeBlock($this->page, 'key-value', ['options' => ['size' => 'xl']]);

    blocksManager($this->page)
        ->mountAction(TestAction::make('edit')->table($block))
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($block->refresh()->data->options)->toBe(['size' => 'xl']);
});
