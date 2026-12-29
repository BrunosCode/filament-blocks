<?php

namespace BrunosCode\FilamentBlocks\Schema;

use BrunosCode\Blocks\Attributes\Translatable;
use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\FilamentBlocks\Attributes\Media;
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Forms\Components\BlockMediaUpload;
use Closure;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\DataProperty;

/**
 * The Filament form of a block class. The state has the shared fields under
 * `data` and the #[Translatable] ones under `translations.{locale}`, plus one
 * upload per #[Media] collection.
 */
final class BlockSchema
{
    /**
     * @param  class-string<BlockData>  $blockClass
     */
    public function __construct(public readonly string $blockClass) {}

    /**
     * @param  class-string<BlockData>  $blockClass
     */
    public static function for(string $blockClass): self
    {
        return new self($blockClass);
    }

    /**
     * The form of the block: the one written by the class when it implements
     * HasFilamentSchema, the generated one otherwise.
     *
     * @return array<int, Component>
     */
    public function components(): array
    {
        if (is_subclass_of($this->blockClass, HasFilamentSchema::class)) {
            return $this->blockClass::filamentSchema($this);
        }

        return $this->defaultComponents();
    }

    /**
     * @return array<int, Component>
     */
    public function defaultComponents(): array
    {
        return array_values(array_filter([
            ...$this->sharedFields(),
            $this->translations(),
            ...$this->media(),
        ]));
    }

    /**
     * The state path of a property: `data.{key}`, or `translations.{locale}.{key}`.
     */
    public function path(string $property, ?string $locale = null): string
    {
        $key = $this->property($property)->outputMappedName ?? $property;

        return $locale === null ? "data.{$key}" : "translations.{$locale}.{$key}";
    }

    /**
     * The generated field of a property. Pass the locale for a #[Translatable] one.
     */
    public function field(string $property, ?string $locale = null): Component
    {
        $dataProperty = $this->property($property);

        if ($this->isTranslatable($dataProperty) !== ($locale !== null)) {
            throw new InvalidArgumentException($locale === null
                ? "{$this->blockClass}::\${$property} is translatable: pass the locale."
                : "{$this->blockClass}::\${$property} is not translatable: pass no locale.");
        }

        return (new FieldFactory($this->blockClass, $locale))
            ->make(
                $dataProperty,
                $this->path($property, $locale),
                $dataProperty->outputMappedName ?? $property,
                // Left empty in another locale, it falls back.
                isOptional: $locale !== null && $locale !== Locales::fallback(),
            );
    }

    /**
     * The fields of the properties that are not translated.
     *
     * @return list<Component>
     */
    public function sharedFields(): array
    {
        return array_map(
            fn (DataProperty $property): Component => $this->field($property->name),
            $this->editableProperties(translatable: false),
        );
    }

    /**
     * The fields of the #[Translatable] properties in a locale.
     *
     * @return list<Component>
     */
    public function translatedFields(string $locale): array
    {
        return array_map(
            fn (DataProperty $property): Component => $this->field($property->name, $locale),
            $this->editableProperties(translatable: true),
        );
    }

    /**
     * One tab per locale; null when the class has no #[Translatable] property
     * and no schema is given.
     *
     * @param  (Closure(string $locale): array<int, Component>)|null  $schema  The fields of a tab; the generated ones when null.
     */
    public function translations(?Closure $schema = null): ?Tabs
    {
        if ($schema === null && $this->editableProperties(translatable: true) === []) {
            return null;
        }

        $schema ??= fn (string $locale): array => $this->translatedFields($locale);

        return Tabs::make('translations')
            ->tabs(array_map(
                fn (string $locale): Tab => Tab::make(self::localeLabel($locale))
                    ->key("translations-{$locale}")
                    ->schema($schema($locale)),
                Locales::available(),
            ))
            ->columnSpanFull();
    }

    /**
     * One collapsible section per #[Media] attribute of the class.
     *
     * @return list<Section>
     */
    public function media(): array
    {
        $sections = [];

        foreach ((new ReflectionClass($this->blockClass))->getAttributes(Media::class) as $attribute) {
            $media = $attribute->newInstance();

            if (! class_exists(SpatieMediaLibraryFileUpload::class)) {
                throw new LogicException('The #[Media] attribute requires filament/spatie-laravel-media-library-plugin.');
            }

            $upload = BlockMediaUpload::make("media.{$media->collection}")
                ->collection($media->collection)
                ->hiddenLabel()
                ->multiple($media->multiple)
                ->reorderable($media->multiple)
                ->columnSpanFull();

            if ($media->image) {
                $upload->image()->imageEditor($media->imageEditor);
            }

            if ($media->acceptedFileTypes !== []) {
                $upload->acceptedFileTypes($media->acceptedFileTypes);
            }

            if ($media->maxSize !== null) {
                $upload->maxSize($media->maxSize);
            }

            if ($media->helperText !== null) {
                $upload->helperText($media->helperText);
            }

            $sections[] = Section::make($media->label ?? ucfirst($media->collection))
                ->schema([$upload])
                ->collapsible()
                ->collapsed($media->collapsed)
                ->columnSpanFull();
        }

        return $sections;
    }

    public static function localeLabel(string $locale): string
    {
        $label = config("filament-blocks.locale_labels.{$locale}");

        return is_string($label) && $label !== '' ? $label : strtoupper($locale);
    }

    /**
     * @return list<DataProperty>
     */
    public function editableProperties(bool $translatable): array
    {
        return array_values(array_filter(
            $this->properties(),
            fn (DataProperty $property): bool => $this->isTranslatable($property) === $translatable,
        ));
    }

    /**
     * @return list<DataProperty>
     */
    private function properties(): array
    {
        return app(DataConfig::class)
            ->getDataClass($this->blockClass)
            ->properties
            ->filter(fn (DataProperty $property): bool => ! $property->computed)
            ->values()
            ->all();
    }

    private function property(string $name): DataProperty
    {
        foreach ($this->properties() as $property) {
            if ($property->name === $name) {
                return $property;
            }
        }

        throw new InvalidArgumentException("{$this->blockClass} has no editable property \${$name}.");
    }

    private function isTranslatable(DataProperty $property): bool
    {
        return $property->attributes->has(Translatable::class);
    }
}
