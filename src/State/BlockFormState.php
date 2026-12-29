<?php

namespace BrunosCode\FilamentBlocks\State;

use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\Blocks\Support\InputNames;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Contracts\HasFilamentSchema;
use BrunosCode\FilamentBlocks\Exceptions\UnsupportedBlockField;
use BrunosCode\FilamentBlocks\Schema\FieldFactory;
use BrunosCode\FilamentBlocks\Support\StoredNames;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;

/**
 * Moves a block between its model and the state of its Filament form:
 *
 *     ['data' => [shared fields], 'translations' => [locale => [translated fields]]]
 *
 * Translations are read as stored, without the fallback locale, so that an
 * empty locale stays empty in the form and saving never copies the fallback
 * values into it. A field missing from the state, because the form does not
 * show it, keeps its stored value.
 */
final class BlockFormState
{
    /**
     * @return array{data: array<string, mixed>, translations: array<string, array<string, mixed>>}
     */
    public static function fromRecord(Block $block): array
    {
        $class = self::classFor($block);

        if ($class === null) {
            return ['data' => [], 'translations' => []];
        }

        if (! is_subclass_of($class, TranslatableBlockData::class)) {
            return ['data' => self::toForm($class, self::sharedValues($block, $class) ?? self::defaults($class)), 'translations' => []];
        }

        return [
            'data' => self::toForm($class, self::sharedValues($block, $class) ?? array_diff_key(self::defaults($class), array_flip($class::translatableFields()))),
            'translations' => array_map(
                fn (array $values): array => self::toForm($class, $values),
                self::translatedValues($block, $class),
            ),
        ];
    }

    /**
     * Validates the form state with the laravel-data rules of the block class,
     * every locale with its fallback values, then sets it on the block. The
     * block still has to be saved.
     *
     * @param  array<string, mixed>  $state
     * @param  string  $errorPrefix  Prepended to the error keys: the state path of the form.
     *
     * @throws ValidationException
     */
    public static function apply(Block $block, array $state, string $errorPrefix = ''): void
    {
        $class = self::classFor($block) ?? throw new \LogicException("No block class is registered for the type [{$block->blockType()}].");

        $shared = self::fromForm($class, (array) ($state['data'] ?? []));

        if (! is_subclass_of($class, TranslatableBlockData::class)) {
            self::validate([['payload' => [...self::sharedValues($block, $class) ?? [], ...$shared], 'locale' => null]], $class, [], $errorPrefix);

            $block->setAttribute('data', $shared);

            return;
        }

        $fields = $class::translatableFields();
        $fallbackLocale = Locales::fallback();
        $translations = [];
        $changes = [];

        foreach (self::translatedValues($block, $class) as $locale => $stored) {
            $values = array_intersect_key(self::fromForm($class, (array) ($state['translations'][$locale] ?? [])), array_flip($fields));

            // An empty list or section falls back too, like an empty text.
            $changes[$locale] = $locale === $fallbackLocale
                ? $values
                : array_map(fn (mixed $value): mixed => is_array($value) && ! self::hasValues($value) ? null : $value, $values);
            $translations[$locale] = [...$stored, ...$changes[$locale]];
        }

        $localesToSave = array_values(array_filter(
            Locales::available(),
            fn (string $locale): bool => self::hasValues($translations[$locale])
                || ($block->exists && $block->blockTranslationPayload($locale) !== []),
        ));

        $payloads = array_map(fn (string $locale): array => [
            'locale' => $locale,
            'payload' => [
                ...self::sharedValues($block, $class) ?? [],
                ...$shared,
                ...array_filter($translations[$fallbackLocale], fn (mixed $value): bool => $value !== null),
                ...array_filter($translations[$locale], fn (mixed $value): bool => $value !== null),
            ],
        ], array_values(array_unique([$fallbackLocale, ...$localesToSave])));

        self::validate($payloads, $class, $fields, $errorPrefix);

        $block->setBlockLocale($fallbackLocale);
        $block->setAttribute('data', [...$shared, ...$changes[$fallbackLocale]]);

        foreach ($localesToSave as $locale) {
            $block->putTranslation($locale, $changes[$locale]);
        }
    }

    /**
     * The stored values that are not translated, in the current shape of the
     * class; null for a block without data.
     *
     * @param  class-string<BlockData>  $class
     * @return array<string, mixed>|null
     */
    private static function sharedValues(Block $block, string $class): ?array
    {
        $data = $block->dataFor(Locales::fallback());

        if (! $data instanceof BlockData) {
            return null;
        }

        return is_subclass_of($class, TranslatableBlockData::class)
            ? array_diff_key($data->toArray(), array_flip($class::translatableFields()))
            : $data->toArray();
    }

    /**
     * The stored translations of every locale, without fallback, in the
     * current shape of the class.
     *
     * @param  class-string<TranslatableBlockData>  $class
     * @return array<string, array<string, mixed>>
     */
    private static function translatedValues(Block $block, string $class): array
    {
        $version = $block->storedBlockDataVersion($class);
        $shared = (array) (json_decode((string) ($block->getAttributes()['data'] ?? 'null'), true) ?? []);
        $translations = [];

        foreach (Locales::available() as $locale) {
            $payload = $block->blockTranslationPayload($locale);

            if ($version < $class::version()) {
                $payload = $class::migrate([...$shared, ...$payload], $version);
            }

            $translations[$locale] = array_intersect_key($payload, array_flip($class::translatableFields()));
        }

        return $translations;
    }

    /**
     * @param  list<array{payload: array<string, mixed>, locale: string|null}>  $payloads
     * @param  class-string<BlockData>  $class
     * @param  list<string>  $translatableFields
     *
     * @throws ValidationException
     */
    private static function validate(array $payloads, string $class, array $translatableFields, string $errorPrefix): void
    {
        $errors = [];
        $prefix = $errorPrefix === '' ? '' : rtrim($errorPrefix, '.').'.';

        foreach ($payloads as ['payload' => $payload, 'locale' => $locale]) {
            try {
                $class::validate(InputNames::apply($class, $payload));
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    $key = StoredNames::path($class, (string) $key);
                    $isTranslated = $locale !== null && in_array(explode('.', $key)[0], $translatableFields, true);
                    $errors[$prefix.($isTranslated ? "translations.{$locale}." : 'data.').$key] = $messages;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Gives the stored values the shape of the form: the rows of a list of
     * lists go under the key of their repeater item.
     *
     * @param  class-string<Data>  $class
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function toForm(string $class, array $values, string $blockClass = '', string $prefix = ''): array
    {
        return self::walk($class, $values, $blockClass === '' ? $class : $blockClass, $prefix, toForm: true);
    }

    /**
     * Gives the form state the stored shape: rows are unwrapped, and a
     * nullable nested Data whose fields are all empty becomes null, so that an
     * untouched section is stored as missing.
     *
     * @param  class-string<Data>  $class
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function fromForm(string $class, array $values): array
    {
        return self::walk($class, $values, $class, '', toForm: false);
    }

    /**
     * @param  class-string<Data>  $class
     * @param  array<string, mixed>  $values
     * @param  class-string<Data>  $blockClass
     * @return array<string, mixed>
     */
    private static function walk(string $class, array $values, string $blockClass, string $prefix, bool $toForm): array
    {
        foreach (app(DataConfig::class)->getDataClass($class)->properties as $property) {
            $key = $property->outputMappedName ?? $property->name;
            $value = $values[$key] ?? null;
            $type = $property->type;

            if (! is_array($value) || $property->computed) {
                continue;
            }

            $isObject = $type->kind->isDataObject() && $type->dataClass !== null;

            if ($toForm && ! $isObject && FieldFactory::hasStringKeys($value) && ! is_subclass_of($blockClass, HasFilamentSchema::class)) {
                throw UnsupportedBlockField::make($blockClass, $prefix.$key, UnsupportedBlockField::KEYED_ARRAY);
            }

            if ($isObject) {
                $value = self::walk($type->dataClass, $value, $blockClass, "{$prefix}{$key}.", $toForm);

                if (! $toForm && $type->isNullable && ! self::hasValues($value)) {
                    $value = null;
                }
            } elseif ($type->kind->isDataCollectable() && $type->dataClass !== null) {
                $value = array_values(array_map(
                    fn (mixed $item): mixed => is_array($item) ? self::walk($type->dataClass, $item, $blockClass, "{$prefix}{$key}.*.", $toForm) : $item,
                    $value,
                ));
            } elseif ($type->kind->isNonDataIteratable() && FieldFactory::isListOfLists($blockClass, $prefix.$key)) {
                $value = array_values(array_map(
                    fn (mixed $row): array => $toForm
                        ? [FieldFactory::LIST_ITEM_KEY => is_array($row) ? array_values($row) : []]
                        : array_values(is_array($row) ? (array) ($row[FieldFactory::LIST_ITEM_KEY] ?? []) : []),
                    $value,
                ));
            } elseif ($type->kind->isNonDataIteratable() && ! FieldFactory::hasStringKeys($value)) {
                $value = array_values($value);
            }

            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * The default values of the class, for a block saved without data.
     *
     * @param  class-string<Data>  $class
     * @return array<string, mixed>
     */
    private static function defaults(string $class): array
    {
        $defaults = [];

        foreach (app(DataConfig::class)->getDataClass($class)->properties as $property) {
            if (! $property->computed && $property->hasDefaultValue) {
                $value = $property->defaultValue;
                $defaults[$property->outputMappedName ?? $property->name] = $value instanceof \BackedEnum ? $value->value : $value;
            }
        }

        return $defaults;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function hasValues(array $values): bool
    {
        foreach ($values as $value) {
            if (is_array($value) ? self::hasValues($value) : ($value !== null && $value !== '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return class-string<BlockData>|null
     */
    private static function classFor(Block $block): ?string
    {
        return app(BlockRegistry::class)->classFor($block->blockType());
    }
}
