<?php

use BrunosCode\FilamentBlocks\Forms\Components\BlocksBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\CreatePageWithBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Filament\Pages\EditPageWithBuilder;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Block;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

function builderForm(Page $page): Testable
{
    return livewire(EditPageWithBuilder::class, ['record' => $page->getKey()]);
}

function builderAction(string $name, array $arguments): TestAction
{
    return TestAction::make($name)->schemaComponent('blocks')->arguments($arguments);
}

/**
 * @return list<string>
 */
function blockTitles(Page $page): array
{
    return $page->blocks()->get()->map(fn (Block $block): string => (string) $block->dataFor('it')->title)->all();
}

it('lists the blocks of the record in order, with type and title', function () {
    $second = makeBlock($this->page, 'hero', ['title' => 'Secondo']);
    $first = makeBlock($this->page, 'notice', ['title' => 'Primo']);
    $second->update(['sort_order' => 9]);

    $form = builderForm($this->page)->assertSeeInOrder(['Avviso · Primo', 'Hero · Secondo']);

    expect(array_keys($form->get('data.blocks')))->toBe(["record-{$first->id}", "record-{$second->id}"]);
});

it('changes, moves, adds and deletes the blocks when the record is saved, not before', function () {
    $first = makeBlock($this->page, 'notice', ['title' => 'Primo'], ['en' => ['title' => 'First']]);
    $second = makeBlock($this->page, 'notice', ['title' => 'Secondo']);
    $third = makeBlock($this->page, 'notice', ['title' => 'Terzo']);

    $form = builderForm($this->page)
        ->set("data.blocks.record-{$first->id}.data.translations.it.title", 'Primo cambiato')
        ->callAction(builderAction('delete', ['item' => "record-{$second->id}"]))
        ->assertActionHidden(builderAction('addBetween', ['afterItem' => "record-{$first->id}"]))
        ->callAction(builderAction('add', ['block' => 'notice']));

    $new = array_key_last($form->get('data.blocks'));
    $form->callAction(builderAction('reorder', ['items' => ["record-{$third->id}", $new, "record-{$first->id}"]]))
        ->set("data.blocks.{$new}.data.translations.it.title", 'Nuovo');

    expect(blockTitles($this->page))->toBe(['Primo', 'Secondo', 'Terzo']);

    $form->call('save')->assertHasNoFormErrors();

    expect(blockTitles($this->page))->toBe(['Terzo', 'Nuovo', 'Primo cambiato'])
        ->and($first->refresh()->blockTranslationPayload('en'))->toBe(['title' => 'First'])
        ->and($second->refresh()->trashed())->toBeTrue();
});

it('does not create the blocks again when the form is saved twice', function () {
    $form = builderForm($this->page)->callAction(builderAction('add', ['block' => 'spacer']));
    $key = array_key_first($form->get('data.blocks'));

    $form->set("data.blocks.{$key}.data.data.size", 3)->call('save')->assertHasNoFormErrors();
    $form->call('save')->assertHasNoFormErrors();

    expect($this->page->blocks()->count())->toBe(1);
});

it('creates a record with its blocks', function () {
    $form = livewire(CreatePageWithBuilder::class)
        ->fillForm(['title' => 'Nuova'])
        ->callAction(builderAction('add', ['block' => 'notice']));
    $key = array_key_first($form->get('data.blocks'));

    $form->set("data.blocks.{$key}.data.translations.it.title", 'Primo')->call('create')->assertHasNoFormErrors();

    expect(blockTitles(Page::query()->where('title', 'Nuova')->sole()))->toBe(['Primo']);
});

it('saves nothing when one of the blocks is not valid', function (string $type, string $field, mixed $value, string $error) {
    $first = makeBlock($this->page, 'notice', ['title' => 'Primo']);

    $form = builderForm($this->page)
        ->set("data.blocks.record-{$first->id}.data.translations.it.title", 'Cambiato')
        ->callAction(builderAction('add', ['block' => $type]));
    $key = array_key_last($form->get('data.blocks'));

    $form->set("data.blocks.{$key}.data.{$field}", $value)
        ->call('save')
        ->assertHasErrors("data.blocks.{$key}.data.{$error}");

    expect(blockTitles($this->page))->toBe(['Primo']);
})->with([
    'rule of the field' => ['hero', 'data.link', 'javascript:alert(1)', 'data.link'],
    'rule of the class' => ['table', 'translations.en.table', ['headers' => [], 'rows' => [['cells' => [['value' => 'a']]]]], 'translations.en.table.headers'],
]);

it('does not store a new record when one of its blocks is not valid', function () {
    $form = livewire(CreatePageWithBuilder::class)
        ->fillForm(['title' => 'Nuova'])
        ->callAction(builderAction('add', ['block' => 'table']));
    $key = array_key_first($form->get('data.blocks'));

    $form->set("data.blocks.{$key}.data.translations.en.table", ['headers' => [], 'rows' => [['cells' => [['value' => 'a']]]]])
        ->call('create')
        ->assertHasErrors("data.blocks.{$key}.data.translations.en.table.headers");

    expect(Page::query()->where('title', 'Nuova')->exists())->toBeFalse();
});

it('keeps the files of each block on that block', function () {
    Storage::fake('public');
    $first = makeBlock($this->page, 'hero', ['title' => 'Primo']);
    $first->addMedia(UploadedFile::fake()->image('uno.jpg'))->toMediaCollection('image');

    $form = builderForm($this->page)->callAction(builderAction('add', ['block' => 'hero']));
    $key = array_key_last($form->get('data.blocks'));

    $form->set("data.blocks.{$key}.data.media.image", [UploadedFile::fake()->image('due.jpg')])
        ->call('save')
        ->assertHasNoFormErrors();

    $second = $this->page->blocks()->get()->last();
    expect($first->refresh()->getFirstMedia('image')->file_name)->not->toBeNull()
        ->and($second->is($first))->toBeFalse()
        ->and($second->getMedia('image'))->toHaveCount(1);

    builderForm($this->page)->set("data.blocks.record-{$first->id}.data.media.image", [])->call('save');
    expect($first->refresh()->getMedia('image'))->toBeEmpty()
        ->and($second->refresh()->getMedia('image'))->toHaveCount(1);
});

it('puts the copy of a block after it', function () {
    $first = makeBlock($this->page, 'notice', ['title' => 'Primo']);
    makeBlock($this->page, 'notice', ['title' => 'Secondo']);

    builderForm($this->page)
        ->callAction(builderAction('clone', ['item' => "record-{$first->id}"]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect(blockTitles($this->page))->toBe(['Primo', 'Primo', 'Secondo']);
});

it('never touches the blocks of another record or of an unknown type', function () {
    $other = Page::query()->create(['title' => 'Altra']);
    $foreign = makeBlock($other, 'notice', ['title' => 'Di un’altra pagina']);
    $unknown = makeBlock($this->page, 'notice', ['title' => 'x']);
    Block::query()->whereKey($unknown)->toBase()->update(['type' => 'removed']);

    builderForm($this->page)
        ->set('data.blocks', ["record-{$foreign->id}" => ['type' => 'notice', 'data' => ['translations' => ['it' => ['title' => 'Intruso']]]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(blockTitles($other))->toBe(['Di un’altra pagina'])
        ->and($unknown->refresh()->trashed())->toBeFalse()
        ->and($unknown->sort_order)->toBe(1)
        ->and($this->page->blocks()->pluck('type')->all())->toBe(['removed', 'notice']);
});

it('offers only the given types', function () {
    $builder = builderForm($this->page)->instance()->getSchemaComponent('form.blocks');
    $names = fn (BlocksBuilder $builder): array => array_values(array_map(fn ($block) => $block->getName(), $builder->getBlockPickerBlocks()));

    expect($names($builder))->toHaveCount(7)
        ->and($names($builder->types(['hero', 'faq'])))->toBe(['faq', 'hero']);
});

it('copies the files of a duplicated block, also when the original is then deleted', function () {
    Storage::fake('public');
    $first = makeBlock($this->page, 'hero', ['title' => 'Primo']);
    $first->addMedia(UploadedFile::fake()->image('uno.jpg'))->toMediaCollection('image');

    $form = builderForm($this->page)->callAction(builderAction('clone', ['item' => "record-{$first->id}"]));
    $copy = array_key_last($form->get('data.blocks'));
    $field = $form->instance()->getSchema('form')->getComponentByStatePath("blocks.{$copy}.data.media.image", withHidden: true);

    // As the browser asks for them.
    $files = $form->instance()->callSchemaComponentMethod($field->getKey(), 'getUploadedFiles');
    expect(array_values($files)[0]['name'])->toBe('uno.jpg');

    $form->set("data.blocks.record-{$first->id}.data.media.image", [])
        ->callAction(builderAction('delete', ['item' => "record-{$first->id}"]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->page->blocks()->sole()->getMedia('image'))->toHaveCount(1);
});

it('puts back the deleted blocks, saved or not', function () {
    Storage::fake('public');
    $first = makeBlock($this->page, 'hero', ['title' => 'Primo']);
    $first->addMedia(UploadedFile::fake()->image('uno.jpg'))->toMediaCollection('image');
    $first->delete();
    $second = makeBlock($this->page, 'notice', ['title' => 'Secondo']);
    makeBlock($this->page, 'notice', ['title' => 'Terzo']);
    $foreign = makeBlock(Page::query()->create(['title' => 'Altra']), 'notice', ['title' => 'x']);
    $foreign->delete();

    $form = builderForm($this->page)->callAction(builderAction('delete', ['item' => "record-{$second->id}"]));

    $form->callAction(builderAction('restoreBlocks', []), ['blocks' => ["record-{$foreign->id}"]])->assertHasActionErrors();
    $form->unmountAction()
        ->callAction(builderAction('restoreBlocks', []), ['blocks' => ["record-{$first->id}", "record-{$second->id}"]])
        ->assertHasNoActionErrors()
        ->assertActionHidden(builderAction('restoreBlocks', []));

    expect($first->refresh()->trashed())->toBeTrue();

    $form->call('save')->assertHasNoFormErrors();

    expect(blockTitles($this->page))->toHaveCount(3)->toContain('Primo', 'Secondo')
        ->and(blockTitles($this->page)[0])->toBe('Terzo')
        ->and($first->refresh()->getMedia('image'))->toHaveCount(1);
});

it('warns once before overwriting the changes of somebody else, and keeps the blocks they added', function (string $change) {
    $first = makeBlock($this->page, 'notice', ['title' => 'Primo']);
    $form = builderForm($this->page)->set("data.blocks.record-{$first->id}.data.translations.it.title", 'Mio');

    $change === 'deleted'
        ? $first->delete()
        : $first->putTranslation('en', ['title' => 'Theirs'])->save();
    makeBlock($this->page, 'notice', ['title' => 'Aggiunto da altri']);

    $form->call('save')->assertHasErrors('data.blocks')->assertNotified(__('filament-blocks::blocks.changed_title'));
    expect(blockTitles($this->page))->not->toContain('Mio');

    $form->call('save')->assertHasNoErrors();
    expect(blockTitles($this->page))->toBe(['Mio', 'Aggiunto da altri'])
        ->and($first->refresh()->trashed())->toBeFalse();

    $form->call('save')->assertHasNoErrors();
})->with(['edited', 'deleted']);

it('does not warn when somebody else only added a block', function () {
    makeBlock($this->page, 'notice', ['title' => 'Primo']);
    $form = builderForm($this->page);
    makeBlock($this->page, 'notice', ['title' => 'Aggiunto da altri']);

    $form->call('save')->assertHasNoErrors();

    expect(blockTitles($this->page))->toBe(['Primo', 'Aggiunto da altri']);
});
