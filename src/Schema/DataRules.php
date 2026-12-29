<?php

namespace BrunosCode\FilamentBlocks\Schema;

use BrunosCode\FilamentBlocks\Support\StoredNames;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;

/**
 * The laravel-data validation rules of a class, keyed by property path with
 * `*` for the items of lists (`table.headers.*`, `items.*.question`). Mapped
 * properties have the name they are stored with, as in the form.
 *
 * laravel-data returns rules only for the keys present in the payload, so the
 * rules are read from a payload that holds every property: null for values,
 * a sample for nested Data and one sample item for Data collections.
 */
final class DataRules
{
    /** @var array<class-string, array<string, array<int, mixed>>> */
    private static array $rules = [];

    /** @var array<class-string, array<string, string>> */
    private static array $messages = [];

    /**
     * @param  class-string<Data>  $class
     * @return array<int, mixed>
     */
    public static function for(string $class, string $path): array
    {
        return self::all($class)[$path] ?? [];
    }

    /**
     * Custom messages of the class for a path, keyed by rule name.
     *
     * @param  class-string<Data>  $class
     * @return array<string, string>
     */
    public static function messagesFor(string $class, string $path): array
    {
        self::$messages[$class] ??= method_exists($class, 'messages') ? (array) $class::messages() : [];
        $messages = [];

        foreach (self::$messages[$class] as $key => $message) {
            $key = StoredNames::path($class, (string) $key);

            if (str_starts_with($key, $path.'.') && ! str_contains(substr($key, strlen($path) + 1), '.')) {
                $messages[substr($key, strlen($path) + 1)] = (string) $message;
            }
        }

        return $messages;
    }

    /**
     * @param  class-string<Data>  $class
     * @return array<string, array<int, mixed>>
     */
    public static function all(string $class): array
    {
        if (isset(self::$rules[$class])) {
            return self::$rules[$class];
        }

        $rules = [];

        foreach ($class::getValidationRules(self::samplePayload($class)) as $key => $keyRules) {
            $rules[StoredNames::path($class, (string) preg_replace('/\.\d+(?=\.|$)/', '.*', (string) $key))] = is_array($keyRules) ? array_values($keyRules) : explode('|', (string) $keyRules);
        }

        return self::$rules[$class] = $rules;
    }

    public static function flush(): void
    {
        self::$rules = [];
        self::$messages = [];
    }

    /**
     * @param  class-string<Data>  $class
     * @return array<string, mixed>
     */
    private static function samplePayload(string $class, int $depth = 0): array
    {
        $payload = [];

        foreach (app(DataConfig::class)->getDataClass($class)->properties as $property) {
            if ($property->computed) {
                continue;
            }

            $name = $property->inputMappedName ?? $property->name;
            $dataClass = $property->type->dataClass;

            $payload[$name] = match (true) {
                $dataClass === null || $depth > 5 => null,
                $property->type->kind->isDataObject() => self::samplePayload($dataClass, $depth + 1),
                default => [self::samplePayload($dataClass, $depth + 1)],
            };
        }

        return $payload;
    }
}
