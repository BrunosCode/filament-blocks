---
name: filament-blocks-development
description: "Build and customize the Filament forms of brunoscode/laravel-blocks blocks with brunoscode/filament-blocks. Use when adding or changing the fields of a block in the admin panel, when working with the #[Field], #[RichText] or #[Media] attributes, BlocksBuilder, BlocksRelationManager, BlockSchema, HasFilamentSchema or ConfiguresFilamentFields, or when testing a block form."
---

# Filament Blocks

The form of a block is generated from its laravel-blocks class: properties become fields, laravel-data rules become validation, `#[Translatable]` properties get one tab per locale. To change a form, change the class first. Write a schema by hand only when the generated one does not fit.

For the block classes themselves (storage, translations, relations, versions), use the `laravel-blocks-development` skill.

## Relation manager

Add `BrunosCode\FilamentBlocks\RelationManagers\BlocksRelationManager` to `getRelations()` of any resource whose model uses `HasBlocks`. It lists the blocks, sorts them by drag and drop and has one create action per type. Extend it to change:

- `$title`, `$modelLabel`, `$pluralModelLabel`;
- `$previewProperty`: the property shown in the "Content" column (`title` by default, `null` for none);
- `blockClasses()`: the types that can be added, as `['key' => BlockClass::class]`.

The type of an existing block cannot be changed.

## Builder field

`BrunosCode\FilamentBlocks\Forms\Components\BlocksBuilder::make()` puts the blocks inside the form of their record instead, saved together with it. Use it or the relation manager, not both.

- `types(['hero'])` limits the types that can be added, `previewProperty('name')` changes the text next to the type.
- It does not check the policy of the block model: use `disabled()`, `addable(false)`, `deletable(false)`, `reorderable(false)`.
- `getDraftBlocks()` gives the unsaved blocks as `['id', 'type', 'state']`; `BlockFormState::apply($block, $state)` validates a state and sets it on a block without saving. It throws `ValidationException`.

## Generated fields

| Property | Field |
|----------|-------|
| `string` | `TextInput` |
| `string` with `#[RichText]` | `RichEditor` |
| `int`, `float` | numeric `TextInput` |
| `bool` | `Toggle` |
| backed enum | `Select`; implement Filament's `HasLabel` for the labels |
| `#[In([...])]` | `Select` of the raw values; prefer an enum when labels matter |
| key of a `#[FromRelation]` | searchable `Select` |
| list of keys of a `#[FromRelation]` | sortable `Repeater` of `Select`; the saved order is kept |
| nested `Data` | `Section` |
| collection of `Data` | `Repeater` |
| list of strings | simple `Repeater` |
| list of lists of strings | `Repeater` of rows with cells |

- A list is a list of lists only if `rules()` has the `array` rule on its items: `'rows.*' => ['array']`.
- Any other type throws `UnsupportedBlockField`: implement `HasFilamentSchema` in that block.
- An array with string keys throws it too, since a repeater would lose the keys: use `HasFilamentSchema` with a `KeyValue` field.
- A nullable nested `Data` left empty is stored as `null`; filled in part, its missing required fields are reported on save.
- Mapped properties (`#[MapInputName]`, `#[MapOutputName]`) have their stored name in the state and in the errors.
- Default values of the class are the defaults of the form.

## Attributes

```php
use BrunosCode\FilamentBlocks\Attributes\Field;
use BrunosCode\FilamentBlocks\Attributes\Media;
use BrunosCode\FilamentBlocks\Attributes\RichText;

#[Block('hero', label: 'Hero', icon: 'heroicon-o-photo')]
#[Media('image', label: 'Image', acceptedFileTypes: ['image/jpeg', 'image/png'], maxSize: 5120)]
class HeroBlock extends TranslatableBlockData
{
    public function __construct(
        #[Translatable, Max(255), Field(label: 'Heading', helperText: 'The large text at the top')]
        public ?string $title = null,
        #[Translatable, RichText(['bold', 'italic', 'link'])]
        public ?string $description = null,
        #[Max(255), Field(placeholder: '/contacts')]
        public ?string $link = null,
    ) {}
}
```

- **`#[Field]`**: `label`, `helperText`, `placeholder`, and `titleAttribute`: on the key of a `#[FromRelation]`, the column or accessor used as the option label (by default the first filled one of `name`, `title`, `label`). It changes only the form.
- **`#[RichText]`**: optional toolbar buttons. It also sanitizes the HTML each time the block data is built, so do not add another cast for that. HTML in a property without `#[RichText]` is not sanitized: never print it unescaped.
- **`#[Media]`**: on the class, repeatable. Uploads to a medialibrary collection of the block model. It needs `filament/spatie-laravel-media-library-plugin` and a model in `blocks.model` that implements `HasMedia` and registers the collection. `maxSize` is in kilobytes.
- A deleted related model blocks the save until it is removed or replaced, and `eagerLoad()` does not filter the options.
- Relation selects load every record of the model. For large tables write a select with a server-side search in `HasFilamentSchema`.

## Validation

Put the rules in the class (attributes or `rules()`) and the texts in `messages()`: they apply to the form and to every other write. When the block is saved, it is validated again as a whole, in every locale with its fallback.

A required translated property (`#[Translatable] public string $title`) is required only in the tab of the fallback locale. Fields, lists and nested data left empty in another locale fall back.

Blocks already stored without a value cannot be read once the property is required in the class. In that case keep it nullable and make it required only in the form:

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

It is called for every generated field, once per locale for translated ones. `$property` is a path for nested data, e.g. `table.headers`. Always return the component. Mind the name clash with the `#[Field]` attribute: alias one of the two imports.

## Custom form

Implement `HasFilamentSchema` and reuse the generated pieces that fit:

```php
public static function filamentSchema(BlockSchema $schema): array
{
    return [
        $schema->field('author'),                                 // generated field
        $schema->translations(fn (string $locale): array => [     // locale tabs
            Textarea::make($schema->path('quote', $locale)),      // your own field
        ]),
        ...$schema->media(),
    ];
}
```

Always take the state path of your own fields from `$schema->path()`: a field with another path is not saved. A property that the form does not show keeps its stored value, but a nested `Data` is replaced as a whole: show all its fields. Pass the locale to `field()` and `path()` only for `#[Translatable]` properties. `defaultComponents()` returns the whole generated form.

Set the labels of the locale tabs in `locale_labels` of `config/filament-blocks.php`.

## Testing

The form state has shared fields in `data`, translated ones in `translations.{locale}` and uploads in `media.{collection}`. Create actions are named `create_{key}`, with the key in snake case.

```php
use Filament\Actions\Testing\TestAction;

Livewire::test(BlocksRelationManager::class, ['ownerRecord' => $page, 'pageClass' => EditPage::class])
    ->callAction(TestAction::make('create_hero')->table(), data: [
        'data' => ['link' => '/contacts'],
        'translations' => ['en' => ['title' => 'Welcome']],
    ])
    ->assertHasNoActionErrors();

// Errors use the same paths; to edit: TestAction::make('edit')->table($block)
->assertHasActionErrors(['data.link' => 'regex', 'translations.en.title' => 'required']);
```

- Repeater items have generated keys. To reorder them, mount the action, read the state at `mountedActions.0.data.data.{property}`, set it in the new order and call `callMountedAction()`.
- Items of a relation list are `['key' => $id]`, items of a list of strings `['value' => 'text']`.
- Test your own rules and custom forms, not the generated fields: the package covers them.
