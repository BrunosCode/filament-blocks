<?php

use BrunosCode\FilamentBlocks\Exceptions\UnsupportedBlockField;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use BrunosCode\FilamentBlocks\Schema\FieldFactory;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\HeroBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\SpacerBlock;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Blocks\Variant;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Category;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Page;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Models\Product;
use BrunosCode\FilamentBlocks\Tests\Fixtures\Unregistered\DateBlock;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;

beforeEach(function () {
    $this->page = Page::query()->create(['title' => 'Home']);
});

it('generates a field for each kind of property', function () {
    $manager = blocksManager($this->page)->mountAction(TestAction::make('create_hero')->table());

    expect(modalComponent($manager, 'translations.it.title'))->toBeInstanceOf(TextInput::class)
        ->and(modalComponent($manager, 'translations.en.title'))->toBeInstanceOf(TextInput::class)
        ->and(modalComponent($manager, 'translations.it.description'))->toBeInstanceOf(RichEditor::class)
        ->and(modalComponent($manager, 'data.link'))->toBeInstanceOf(TextInput::class)
        ->and(modalComponent($manager, 'data.variant'))->toBeInstanceOf(Select::class)
        ->and(modalComponent($manager, 'data.align'))->toBeInstanceOf(Select::class)
        ->and(modalComponent($manager, 'data.show_button'))->toBeInstanceOf(Toggle::class)
        ->and(modalComponent($manager, 'data.columns'))->toBeInstanceOf(TextInput::class)
        ->and(modalComponent($manager, 'media.image'))->toBeInstanceOf(SpatieMediaLibraryFileUpload::class);
});

it('takes labels, helper texts and rules from the class', function () {
    $manager = blocksManager($this->page)->mountAction(TestAction::make('create_hero')->table());
    $title = modalComponent($manager, 'translations.it.title');

    expect($title->getLabel())->toBe('Titolo')
        ->and($title->getValidationRules())->toContain('max:255')
        ->and(modalComponent($manager, 'data.show_button')->getLabel())->toBe('Show Button')
        ->and(modalComponent($manager, 'translations.it.description')->getToolbarButtons())->toBe([['bold', 'italic']]);

    $manager->assertMountedActionModalSee('Il titolo grande');
});

it('offers the cases of an enum with their labels and the values of In', function () {
    $manager = blocksManager($this->page)->mountAction(TestAction::make('create_hero')->table());

    expect(modalComponent($manager, 'data.variant')->getOptions())->toBe(['default' => 'Predefinito', 'accent' => 'Accento'])
        ->and(modalComponent($manager, 'data.align')->getOptions())->toBe(['left' => 'left', 'center' => 'center']);
});

it('fills the defaults of the class in a new block', function () {
    blocksManager($this->page)
        ->mountAction(TestAction::make('create_hero')->table())
        ->assertSchemaStateSet(['data.variant' => Variant::Accent, 'data.show_button' => false]);
});

it('puts the translated fields in one tab per locale', function () {
    config()->set('filament-blocks.locale_labels', ['it' => 'Italiano']);

    blocksManager($this->page)
        ->mountAction(TestAction::make('create_hero')->table())
        ->assertMountedActionModalSee(['Italiano', 'EN']);

    expect(BlockSchema::for(HeroBlock::class)->translations())->toBeInstanceOf(Tabs::class)
        ->and(BlockSchema::for(SpacerBlock::class)->translations())->toBeNull();
});

it('picks the related models of a #[FromRelation] key, sorted by label', function () {
    Category::query()->create(['name' => 'Rossi']);
    Category::query()->create(['name' => 'Bianchi']);
    $product = Product::query()->create(['name' => 'Barolo', 'year' => 2019]);

    $manager = blocksManager($this->page)->mountAction(TestAction::make('create_products')->table());
    $products = modalComponent($manager, 'data.product_ids');

    expect(array_values(modalComponent($manager, 'data.category_id')->getOptions()))->toBe(['Bianchi', 'Rossi'])
        ->and($products)->toBeInstanceOf(Repeater::class)
        ->and($products->isReorderable())->toBeTrue()
        ->and($products->getSimpleField())->toBeInstanceOf(Select::class);

    $manager
        ->set('mountedActions.0.data.data.product_ids', ['a' => ['key' => (string) $product->id]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($this->page->blocks()->sole()->data->product_ids)->toBe([$product->id]);
});

it('labels the related models with the title attribute of #[Field]', function () {
    $product = Product::query()->create(['name' => 'Barolo', 'year' => 2019]);

    expect(FieldFactory::relationOptions(Product::class, 'admin_label'))
        ->toBe([$product->id => 'Barolo (2019)']);
});

it('uses the form written by a block class that implements HasFilamentSchema', function () {
    $manager = blocksManager($this->page)->mountAction(TestAction::make('create_custom')->table());

    expect(modalComponent($manager, 'translations.it.quote'))->toBeInstanceOf(Textarea::class)
        ->and(modalComponent($manager, 'data.author'))->toBeInstanceOf(TextInput::class);
});

it('refuses a property it cannot edit, naming the way out', function () {
    BlockSchema::for(DateBlock::class)->components();
})->throws(UnsupportedBlockField::class, 'HasFilamentSchema');
