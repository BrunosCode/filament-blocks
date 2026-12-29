<?php

namespace BrunosCode\FilamentBlocks\Schema;

use BackedEnum;
use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Support\BlockRelation;
use BrunosCode\Blocks\Support\BlockRelations;
use BrunosCode\FilamentBlocks\Attributes\Field as FieldAttribute;
use BrunosCode\FilamentBlocks\Attributes\RichText;
use BrunosCode\FilamentBlocks\Casts\SanitizedHtmlCast;
use BrunosCode\FilamentBlocks\Contracts\ConfiguresFilamentFields;
use BrunosCode\FilamentBlocks\Exceptions\UnsupportedBlockField;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\In;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\DataProperty;
use Spatie\LaravelData\Support\Types\NamedType;

/**
 * Builds the Filament field of one property of a block class, nested Data and
 * lists included. Validation rules come from the laravel-data rules of the
 * block class and are set on the fields that hold a single value; lists and
 * nested Data are validated as a whole by laravel-data when the block is saved.
 */
final class FieldFactory
{
    /** Rules that describe the shape of the state rather than its value. */
    private const array SHAPE_RULES = ['nullable', 'present', 'required', 'array', 'sometimes', 'list'];

    /** The key of the values of a row in a list of lists. */
    public const string LIST_ITEM_KEY = 'cells';

    /**
     * @param  class-string<BlockData>  $blockClass
     */
    public function __construct(
        private readonly string $blockClass,
        private readonly ?string $locale,
    ) {}

    /**
     * @param  string  $statePath  The path of the field in the form state.
     * @param  string  $propertyPath  The path of the property in the block, with `*` for list items.
     * @param  bool  $isOptional  Whether the field can stay empty also when the class requires it.
     */
    public function make(DataProperty $property, string $statePath, string $propertyPath, bool $isOptional = false): Component
    {
        $component = $this->build($property, $statePath, $propertyPath, $isOptional);
        $attribute = $this->fieldAttribute($property);

        if (method_exists($component, 'label')) {
            $component->label($attribute->label ?? Str::headline($property->name));
        }

        if ($component instanceof Field) {
            if ($attribute?->helperText !== null) {
                $component->helperText($attribute->helperText);
            }

            if ($attribute?->placeholder !== null && method_exists($component, 'placeholder')) {
                $component->placeholder($attribute->placeholder);
            }

            if ($property->hasDefaultValue && $property->defaultValue !== null) {
                $component->default($property->defaultValue instanceof BackedEnum ? $property->defaultValue->value : $property->defaultValue);
            }
        }

        if (is_subclass_of($this->blockClass, ConfiguresFilamentFields::class)) {
            $component = $this->blockClass::configureFilamentField(str_replace('.*', '', $propertyPath), $component, $this->locale);
        }

        return $component;
    }

    private function build(DataProperty $property, string $statePath, string $propertyPath, bool $isOptional): Component
    {
        $relation = $this->relationFor($property, $propertyPath);

        if ($relation !== null) {
            return $relation->isMany
                ? $this->relationList($relation, $property, $statePath)
                : $this->relationSelect(Select::make($statePath), $relation, $property);
        }

        $type = $property->type;
        $typeName = $type->type instanceof NamedType ? $type->type->name : $type->type::class;

        if ($type->iterableKeyType === 'string' || self::hasStringKeys($property->defaultValue)) {
            throw UnsupportedBlockField::make($this->blockClass, $propertyPath, UnsupportedBlockField::KEYED_ARRAY);
        }

        if ($type->kind->isDataObject() && $type->dataClass !== null) {
            return Section::make()
                // A section left empty is stored as missing. One filled in part is validated on save.
                ->schema($this->children($type->dataClass, "{$statePath}.", "{$propertyPath}.", $isOptional || $type->isNullable))
                ->columnSpanFull();
        }

        if ($type->kind->isDataCollectable() && $type->dataClass !== null) {
            return Repeater::make($statePath)
                ->schema($this->children($type->dataClass, '', "{$propertyPath}.*.", areOptional: false))
                ->defaultItems(0)
                ->collapsible()
                ->columnSpanFull();
        }

        if ($type->kind->isNonDataIteratable()) {
            return $this->scalarList($property, $statePath, $propertyPath);
        }

        $rules = DataRules::for($this->blockClass, $propertyPath);

        $field = match (true) {
            $property->attributes->has(RichText::class) => $this->richEditor($statePath, $property),
            $type->findAcceptedTypeForBaseType(BackedEnum::class) !== null => Select::make($statePath)
                ->options($type->findAcceptedTypeForBaseType(BackedEnum::class))
                ->native(false),
            $this->inValues($rules) !== null => Select::make($statePath)
                ->options(array_combine($this->inValues($rules), $this->inValues($rules)))
                ->native(false),
            $typeName === 'bool' => Toggle::make($statePath),
            $typeName === 'int' => TextInput::make($statePath)
                ->integer()
                ->dehydrateStateUsing(fn (mixed $state): ?int => self::isBlank($state) ? null : (int) $state),
            $typeName === 'float' => TextInput::make($statePath)
                ->numeric()
                ->dehydrateStateUsing(fn (mixed $state): ?float => self::isBlank($state) ? null : (float) $state),
            $typeName === 'string' => TextInput::make($statePath)
                ->dehydrateStateUsing(fn (mixed $state): mixed => $state === '' ? null : $state),
            default => throw UnsupportedBlockField::make($this->blockClass, $propertyPath, $typeName),
        };

        return $this->withRules($field, $rules, $propertyPath, isToggle: $field instanceof Toggle, isRichText: $field instanceof RichEditor, isOptional: $isOptional);
    }

    /**
     * @param  class-string  $dataClass
     * @return list<Component>
     */
    private function children(string $dataClass, string $statePrefix, string $propertyPrefix, bool $areOptional): array
    {
        $components = [];

        foreach (app(DataConfig::class)->getDataClass($dataClass)->properties as $property) {
            if ($property->computed) {
                continue;
            }

            $name = $property->outputMappedName ?? $property->name;
            $components[] = $this->make($property, $statePrefix.$name, $propertyPrefix.$name, $areOptional);
        }

        return $components;
    }

    /**
     * A list of strings, or a list of lists of strings (the rules of the items
     * include `array`), edited with repeaters.
     */
    private function scalarList(DataProperty $property, string $statePath, string $propertyPath): Repeater
    {
        if (! self::isListOfLists($this->blockClass, $propertyPath)) {
            return Repeater::make($statePath)
                ->simple($this->listItem(TextInput::make('value'), "{$propertyPath}.*"))
                ->defaultItems(0)
                ->reorderable()
                ->columnSpanFull();
        }

        // A list of lists: one repeater item per row, its values under `cells`.
        // BlockFormState wraps and unwraps the rows.
        return Repeater::make($statePath)
            ->schema([
                Repeater::make(self::LIST_ITEM_KEY)
                    ->label(__('filament-blocks::blocks.cells'))
                    ->hiddenLabel()
                    ->addActionLabel(__('filament-blocks::blocks.add_cell'))
                    ->simple($this->listItem(TextInput::make('value'), "{$propertyPath}.*.*"))
                    ->defaultItems(0)
                    ->reorderable()
                    ->grid(3),
            ])
            ->defaultItems(0)
            ->reorderable()
            ->collapsible()
            ->columnSpanFull();
    }

    /**
     * Whether a property path holds a list of lists of scalars, by the rules of its items.
     *
     * @param  class-string<Data>  $blockClass
     */
    public static function isListOfLists(string $blockClass, string $propertyPath): bool
    {
        return in_array('array', DataRules::for($blockClass, "{$propertyPath}.*"), true);
    }

    /**
     * Whether the keys of an array matter: a repeater would lose them.
     */
    public static function hasStringKeys(mixed $value): bool
    {
        return is_array($value) && array_filter(array_keys($value), is_string(...)) !== [];
    }

    private function listItem(TextInput $field, string $propertyPath): TextInput
    {
        $field->hiddenLabel();

        return $this->withRules($field, DataRules::for($this->blockClass, $propertyPath), $propertyPath);
    }

    private function richEditor(string $statePath, DataProperty $property): RichEditor
    {
        $editor = RichEditor::make($statePath)
            ->columnSpanFull()
            ->mutateDehydratedStateUsing(fn (mixed $state): mixed => is_string($state) ? self::cleanHtml($state) : $state);
        $buttons = $property->attributes->first(RichText::class)?->toolbarButtons;

        if ($buttons !== null) {
            $editor->toolbarButtons($buttons);
        }

        return $editor;
    }

    /**
     * Sanitized here too, because a translation is stored as it comes from the
     * form. An emptied editor holds `<p></p>`: stored as null, so the fallback
     * locale applies.
     */
    private static function cleanHtml(string $html): ?string
    {
        $html = SanitizedHtmlCast::sanitize($html);

        return trim(html_entity_decode(strip_tags($html, '<img><hr>'))) === '' ? null : $html;
    }

    private function relationList(BlockRelation $relation, DataProperty $property, string $statePath): Repeater
    {
        $select = Select::make('key')->hiddenLabel()->required()->distinct();

        return Repeater::make($statePath)
            ->simple($this->relationSelect($select, $relation, $property))
            ->defaultItems(0)
            ->reorderable()
            ->columnSpanFull();
    }

    private function relationSelect(Select $select, BlockRelation $relation, DataProperty $property): Select
    {
        $titleAttribute = $this->fieldAttribute($property)?->titleAttribute;
        $model = $relation->model;
        $isIntegerKey = (new $model)->getKeyType() === 'int';

        return $select
            ->options(fn (): array => self::relationOptions($model, $titleAttribute))
            ->searchable()
            ->native(false)
            ->dehydrateStateUsing(fn (mixed $state): mixed => match (true) {
                self::isBlank($state) => null,
                $isIntegerKey => (int) $state,
                default => $state,
            });
    }

    /**
     * Options for a #[FromRelation] key, sorted by label.
     *
     * @param  class-string<Model>  $model
     * @return array<int|string, string>
     */
    public static function relationOptions(string $model, ?string $titleAttribute): array
    {
        return $model::query()
            ->get()
            ->mapWithKeys(fn (Model $record): array => [$record->getKey() => self::optionLabel($record, $titleAttribute)])
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->all();
    }

    private static function optionLabel(Model $record, ?string $titleAttribute): string
    {
        foreach ($titleAttribute === null ? ['name', 'title', 'label'] : [$titleAttribute] as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return (string) $record->getKey();
    }

    private function relationFor(DataProperty $property, string $propertyPath): ?BlockRelation
    {
        if (str_contains($propertyPath, '.')) {
            return null;
        }

        foreach (BlockRelations::for($this->blockClass) as $relation) {
            if ($relation->key === $property->name) {
                return $relation;
            }
        }

        return null;
    }

    /**
     * @template TField of Field
     *
     * @param  TField  $field
     * @param  array<int, mixed>  $rules
     * @return TField
     */
    private function withRules(Field $field, array $rules, string $propertyPath, bool $isToggle = false, bool $isRichText = false, bool $isOptional = false): Field
    {
        if (in_array('required', $rules, true) && ! $isToggle && ! $isOptional) {
            $field->required();
        }

        if (! $isRichText && ! $isToggle) {
            $field->rules(array_values(array_filter(
                $rules,
                fn (mixed $rule): bool => ! is_string($rule) || ! in_array($rule, self::SHAPE_RULES, true),
            )));
        }

        $messages = DataRules::messagesFor($this->blockClass, str_replace('.*', '', $propertyPath));

        if ($messages !== []) {
            $field->validationMessages($messages);
        }

        return $field;
    }

    /**
     * @param  array<int, mixed>  $rules
     * @return list<string>|null
     */
    private function inValues(array $rules): ?array
    {
        foreach ($rules as $rule) {
            if ($rule instanceof In) {
                return array_map(
                    fn (string $value): string => trim($value, '"'),
                    str_getcsv(Str::after((string) $rule, 'in:'), escape: '\\'),
                );
            }
        }

        return null;
    }

    private function fieldAttribute(DataProperty $property): ?FieldAttribute
    {
        return $property->attributes->first(FieldAttribute::class);
    }

    private static function isBlank(mixed $state): bool
    {
        return $state === null || $state === '';
    }
}
