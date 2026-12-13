<?php

namespace BrunosCode\FilamentBlocks\State;

use BrunosCode\Blocks\BlockData;
use BrunosCode\Blocks\Models\Block;
use BrunosCode\Blocks\Support\BlockRegistry;
use BrunosCode\Blocks\Support\Locales;
use BrunosCode\Blocks\TranslatableBlockData;
use BrunosCode\FilamentBlocks\Schema\FieldFactory;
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
 * values into it.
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
            $data = $block->data;

            return ['data' => self::toForm($class, $data instanceof BlockData ? $data->toArray() : self::defaults($class)), 'translations' => []];
        }

        $fields = array_flip($class::translatableFields());
        $fallback = $block->dataFor(Locales::fallback());
        $version = $block->storedBlockDataVersion($class);
        $storedShared = (array) (json_decode((string) ($block->getAttributes()['data'] ?? 'null'), true) ?? []);
        $translations = [];

        foreach (Locales::available() as $locale) {
            $payload = $block->blockTranslationPayload($locale);

            if ($version < $class::version()) {
                $payload = $class::migrate([...$storedShared, ...$payload], $version);
            }

            $translations[$locale] = self::toForm($class, array_intersect_key($payload, $fields));
        }

        return [
            'data' => self::toForm($class, array_diff_key($fallback instanceof BlockData ? $fallback->toArray() : self::defaults($class), $fields)),
            'translations' => $translations,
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
            self::validate([['payload' => $shared, 'locale' => null]], $class, [], $errorPrefix);

            $block->setAttribute('data', $shared);

            return;
        }

        $fields = $class::translatableFields();
        $fallbackLocale = Locales::fallback();
        $translations = [];

        foreach (Locales::available() as $locale) {
            $values = self::fromForm($class, (array) ($state['translations'][$locale] ?? []));
            $translations[$locale] = [...array_fill_keys($fields, null), ...array_intersect_key($values, array_flip($fields))];
        }

        $localesToSave = array_values(array_filter(
            Locales::available(),
            fn (string $locale): bool => self::hasValues($translations[$locale])
                || ($block->exists && $block->blockTranslationPayload($locale) !== []),
        ));

        $payloads = array_map(fn (string $locale): array => [
            'locale' => $locale,
            'payload' => [
                ...$shared,
                ...array_filter($translations[$fallbackLocale], fn (mixed $value): bool => $value !== null),
                ...array_filter($translations[$locale], fn (mixed $value): bool => $value !== null),
            ],
        ], array_values(array_unique([$fallbackLocale, ...$localesToSave])));

        self::validate($payloads, $class, $fields, $errorPrefix);

        $block->setBlockLocale($fallbackLocale);
        $block->setAttribute('data', [...$shared, ...$translations[$fallbackLocale]]);

        foreach ($localesToSave as $locale) {
            $block->putTranslation($locale, $translations[$locale]);
        }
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
                $class::validate($payload);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $key => $messages) {
                    $isTranslated = $locale !== null && in_array(explode('.', (string) $key)[0], $translatableFields, true);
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

            if ($type->kind->isDataObject() && $type->dataClass !== null) {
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
            } elseif ($type->kind->isNonDataIteratable()) {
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
