# Filament Blocks

> Filament forms, a builder field and a relation manager for [laravel-blocks](https://github.com/BrunosCode/laravel-blocks), generated from the block classes.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/brunoscode/filament-blocks.svg?style=flat-square)](https://packagist.org/packages/brunoscode/filament-blocks)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/BrunosCode/filament-blocks/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/BrunosCode/filament-blocks/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/BrunosCode/filament-blocks/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/BrunosCode/filament-blocks/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![PHPStan](https://img.shields.io/github/actions/workflow/status/BrunosCode/filament-blocks/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/BrunosCode/filament-blocks/actions?query=workflow%3APHPStan+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/brunoscode/filament-blocks.svg?style=flat-square)](https://packagist.org/packages/brunoscode/filament-blocks)
[![License](https://img.shields.io/packagist/l/brunoscode/filament-blocks.svg?style=flat-square)](LICENSE.md)

> [!WARNING]
> Early development (`0.x`). The API may change before `1.0`.

The fields of a block are usually written twice: in the code that renders it and in the admin form that edits it. The two drift apart as soon as a field, or a validation rule, is changed in only one place. With laravel-blocks every block type is already a laravel-data class, so this package reads that class and builds its Filament form: the fields, the validation rules, one tab per locale for translated text. Adding a property to the class adds the field to the form.

## Table of Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [The Builder Field](#the-builder-field)
- [The Relation Manager](#the-relation-manager)
- [Generated Fields](#generated-fields)
- [Field Settings](#field-settings)
- [Related Models](#related-models)
- [Media](#media)
- [Translations](#translations)
- [Validation](#validation)
- [Custom Forms](#custom-forms)
- [Laravel Boost](#laravel-boost)
- [Testing](#testing)
- [Changelog](#changelog)
- [Credits](#credits)
- [Contributing](#contributing)
- [License](#license)

## Requirements

| Filament | Laravel | PHP |
|----------|---------|-----|
| 5.x | 12.x, 13.x | 8.3, 8.4, 8.5 |

## Installation

Install and set up [laravel-blocks](https://github.com/BrunosCode/laravel-blocks#installation) first, then:

```bash
composer require brunoscode/filament-blocks
```

Optionally publish the config file, to set the labels of the locale tabs, and the translations (English and Italian are included):

```bash
php artisan vendor:publish --tag="filament-blocks-config"
php artisan vendor:publish --tag="filament-blocks-translations"
```

## The Builder Field

`BlocksBuilder` puts the blocks inside the form of the record that owns them. They are added at the end, dragged into place, edited, duplicated and deleted there, and saved together with the record, on the create page too:

```php
use BrunosCode\FilamentBlocks\Forms\Components\BlocksBuilder;

public static function form(Schema $schema): Schema
{
    return $schema->components([
        TextInput::make('title'),
        BlocksBuilder::make(),
    ]);
}
```

The model uses the `HasBlocks` trait. `types(['hero', 'table'])` limits the types that can be added, `previewProperty('name')` changes the text shown next to the type of a block (`title` by default). It extends the `Builder` of Filament, so its other methods work too.

- Every block is validated before anything is saved: an invalid block stops the whole form.
- Blocks of an unregistered type are not listed, and are left as they are.
- The delete button shows only on an open block.
- A duplicated block gets a copy of the files of the original.
- "Deleted blocks" lists the soft-deleted blocks, and those just deleted in the form, and puts them back at the end of the form.
- When somebody else changed a block after the form was opened, the first save stops with a warning and the second one overwrites it. Blocks that somebody else added are always kept, at the end.
- The order saved is the one of the form: a new order given by somebody else in the meantime is overwritten without a warning.
- Without `SoftDeletes` on the block model, a block deleted in the form is gone for good once the form is saved.
- Whoever can save the record can change its blocks: a policy of the block model is not checked. To limit it, use `disabled()`, `addable(false)`, `deletable(false)` or `reorderable(false)`. The relation manager does follow the policy.

`getDraftBlocks()` returns the blocks as they are in the form, not saved, for a preview. `BlockFormState::apply()` validates such a state and sets it on a block, without saving it:

```php
use BrunosCode\FilamentBlocks\State\BlockFormState;
use Illuminate\Validation\ValidationException;

$blocks = [];

foreach ($builder->getDraftBlocks() as ['id' => $id, 'type' => $type, 'state' => $state]) {
    $block = $page->blocks()->find($id) ?? $page->blocks()->make(['type' => $type]);

    try {
        BlockFormState::apply($block, $state);
        $blocks[] = $block;
    } catch (ValidationException) {
        // Not valid yet: left out of the preview.
    }
}
```

Use either the field or the relation manager for a resource, not both.

## The Relation Manager

Register `BlocksRelationManager` in the resource of any model that uses the `HasBlocks` trait:

```php
use BrunosCode\FilamentBlocks\RelationManagers\BlocksRelationManager;

public static function getRelations(): array
{
    return [
        BlocksRelationManager::class,
    ];
}
```

It lists the blocks of the record, sortable by drag and drop. "Add block" shows the registered types with the label and icon of their `#[Block]` attribute, and each type opens its own form. The type of an existing block cannot be changed.

When the block model uses `SoftDeletes`, the trashed filter and the restore and force delete actions are added.

Extend the class to change it:

```php
use BrunosCode\FilamentBlocks\RelationManagers\BlocksRelationManager as BaseBlocksRelationManager;
use Illuminate\Support\Arr;

class BlocksRelationManager extends BaseBlocksRelationManager
{
    protected static ?string $title = 'Page content';

    /** The property shown in the "Content" column; null for none. */
    protected static ?string $previewProperty = 'title';

    /** The types that can be added here. */
    protected function blockClasses(): array
    {
        return Arr::only(parent::blockClasses(), ['hero', 'table']);
    }
}
```

## Generated Fields

| Property | Field |
|----------|-------|
| `string` | `TextInput` |
| `string` with `#[RichText]` | `RichEditor` |
| `int`, `float` | numeric `TextInput` |
| `bool` | `Toggle` |
| backed enum | `Select`, with the labels of Filament's `HasLabel` when implemented |
| `#[In([...])]` | `Select` of the allowed values |
| key of a `#[FromRelation]` | searchable `Select` |
| list of keys of a `#[FromRelation]` | sortable `Repeater` of `Select` |
| nested `Data` | `Section` with its fields |
| collection of `Data` | `Repeater` with their fields |
| list of strings | simple `Repeater` |
| list of lists of strings | `Repeater` of rows, each with its cells |

Default values of the class are the defaults of the form. Any other type throws `UnsupportedBlockField`: write that form yourself (see [Custom forms](#custom-forms)).

An array whose keys matter (`array<string, string>`) throws it too, because a repeater would lose the keys. When the class does not tell, the error comes when a block with such an array is opened. Edit it with a field of your own:

```php
use Filament\Forms\Components\KeyValue;

public static function filamentSchema(BlockSchema $schema): array
{
    return [KeyValue::make($schema->path('options'))];
}
```

A nullable nested `Data` left empty is stored as `null`, so its required fields are not marked in the form. When only some are filled, the missing ones are reported on save. A toggle, or a field with a default value, counts as filled.

Properties mapped with `#[MapInputName]` or `#[MapOutputName]` work: in the form, and in the errors, they have the name they are stored with.

A list counts as a list of lists when its items have the `array` rule:

```php
class TableData extends Data
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    public function __construct(
        public array $headers = [],
        public array $rows = [],
    ) {}

    public static function rules(): array
    {
        return [
            'headers.*' => ['string', 'max:255'],
            'rows.*' => ['array'],
            'rows.*.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
```

## Field Settings

`#[Field]` sets the texts of a field, `#[RichText]` turns a string into a rich editor. They change only the form:

```php
use BrunosCode\Blocks\Attributes\Block;
use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Attributes\Field;
use BrunosCode\FilamentBlocks\Attributes\RichText;
use Spatie\LaravelData\Attributes\Validation\Max;

#[Block('hero', label: 'Hero', icon: 'heroicon-o-photo')]
class HeroBlock extends TranslatableBlockData
{
    public function __construct(
        #[Translatable, Max(255), Field(label: 'Heading', helperText: 'The large text at the top')]
        public ?string $title = null,
        #[Translatable, RichText(['bold', 'italic', 'link'])]
        public ?string $description = null,
        #[Field(placeholder: 'https://…')]
        public ?string $link = null,
    ) {}
}
```

Without a label, the property name is used (`text_variant` becomes "Text Variant"). `#[RichText]` without arguments keeps the default Filament toolbar.

`#[RichText]` also sanitizes the HTML with Filament's sanitizer: scripts, event handlers and `javascript:` links are removed. It is a laravel-data cast, so it applies every time the block data is built, from the form, from your code or from the database, and `$block->data` is safe to print unescaped. A translation written with `putTranslation()` is stored as given and sanitized when read. To allow other tags or attributes, bind your own `Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig` in the container; it applies to all of Filament.

An emptied editor is stored as `null`.

## Related Models

The key of a `#[FromRelation]` property becomes a select of the models. Choose the option label with `titleAttribute`, which can be a column or an accessor; without it, the first filled one of `name`, `title` and `label` is used, then the key.

```php
#[Block('products', label: 'Products')]
class ProductsBlock extends BlockData
{
    /** @var Collection<int, Product> */
    #[FromRelation(Product::class, key: 'product_ids')]
    public Collection $products;

    /**
     * @param  list<int>  $product_ids
     */
    public function __construct(
        #[Present, Field(label: 'Products', titleAttribute: 'admin_label')]
        public array $product_ids = [],
    ) {}
}
```

A list of keys is sorted by drag and drop, and the models are loaded in the saved order. `#[Present]` lets the list be empty.

A block whose related model was deleted cannot be saved until that model is removed from the list or replaced. The options are not filtered by `eagerLoad()`: a model that the site skips, e.g. an unpublished one, can still be picked.

The options load every record of the model, so this fits small tables. For large ones, write a select with a server-side search (see [Custom forms](#custom-forms)).

## Media

`#[Media]` adds an upload for a [spatie/laravel-medialibrary](https://spatie.be/docs/laravel-medialibrary) collection. It needs the Filament plugin:

```bash
composer require filament/spatie-laravel-media-library-plugin
```

```php
use BrunosCode\FilamentBlocks\Attributes\Media;

#[Block('hero', label: 'Hero')]
#[Media('image', label: 'Image', acceptedFileTypes: ['image/jpeg', 'image/png'], maxSize: 5120)]
class HeroBlock extends TranslatableBlockData
{
    // …
}
```

The files belong to the block model, not to its data: use your own model in `blocks.model`, with `HasMedia` and the collection registered. Repeat the attribute for more collections. The other options are `helperText`, `image` (`true` by default; set it to `false` for other files), `imageEditor`, `multiple` and `collapsed`. `maxSize` is in kilobytes.

## Translations

The `#[Translatable]` properties are shown in one tab per locale of `blocks.locales`. Set the tab labels in `config/filament-blocks.php`; without a label, the upper-cased locale is shown:

```php
'locale_labels' => [
    'en' => 'English',
    'it' => 'Italiano',
],
```

Each tab shows only what is stored for its locale, not the fallback value. A field left empty, lists and nested data included, falls back on the site to the fallback locale, and a locale left empty is not stored. So a list cannot be empty in one locale only.

A required property (`#[Translatable] public string $title`) is required only in the tab of the fallback locale. The fields of a list item are required in every locale.

## Validation

The rules come from the block class, laravel-data attributes and `rules()` included, and the messages from `messages()`. Fields that hold a single value are checked by Filament. When the block is saved, laravel-data validates it as a whole, in every locale with its fallback, and the errors are shown on the form.

## Custom Forms

To adjust some generated fields, implement `ConfiguresFilamentFields`. The method is called for every field and, for translatable properties, once per locale. Here a nullable title is required in the form only, so that the blocks already stored without one can still be read:

```php
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\FilamentBlocks\Contracts\ConfiguresFilamentFields;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;

public static function configureFilamentField(string $property, Component $component, ?string $locale): Component
{
    if ($property === 'title' && $component instanceof Field) {
        $component->required($locale === Locales::fallback());
    }

    return $component;
}
```

Fields of nested data are passed with their path, e.g. `table.headers`.

To write the whole form, implement `HasFilamentSchema`. The `BlockSchema` gives the generated pieces, so you can reuse the ones that fit:

```php
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Schema\BlockSchema;
use Filament\Forms\Components\Textarea;

#[Block('quote', label: 'Quote')]
class QuoteBlock extends TranslatableBlockData implements HasFilamentSchema
{
    public function __construct(
        #[Translatable]
        public ?string $quote = null,
        public ?string $author = null,
    ) {}

    public static function filamentSchema(BlockSchema $schema): array
    {
        return [
            $schema->field('author'),
            $schema->translations(fn (string $locale): array => [
                Textarea::make($schema->path('quote', $locale)),
            ]),
            ...$schema->media(),
        ];
    }
}
```

A property that the form does not show, or a hidden field, keeps its stored value. This does not go inside nested data: a `Data` property is replaced as a whole, so show all its fields. In a new block, a required property that is not in the form makes the save fail: give it a default.

| Method | Returns |
|--------|---------|
| `field($property, $locale)` | the generated field; pass the locale only for a translatable property |
| `path($property, $locale)` | the state path to use in your own field |
| `sharedFields()` | the fields that are not translated |
| `translatedFields($locale)` | the translated fields in a locale |
| `translations($schema)` | the locale tabs, with the generated fields or yours |
| `media()` | the `#[Media]` uploads |
| `defaultComponents()` | the whole generated form |

## Laravel Boost

The package ships a [Laravel Boost](https://github.com/laravel/boost) skill, `filament-blocks-development`. Run `php artisan boost:install` in your app and select this package to add it.

## Testing

```bash
composer test
composer analyse
```

## Changelog

Please see [CHANGELOG.md](CHANGELOG.md) for what has changed recently.

## Credits

- [BrunosCode](https://github.com/BrunosCode)
- [All Contributors](https://github.com/BrunosCode/filament-blocks/graphs/contributors)

## Contributing

Contributions are welcome! Please submit a pull request or open an issue to discuss what you would like to change.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
