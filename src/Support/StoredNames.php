<?php

namespace BrunosCode\FilamentBlocks\Support;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;

/**
 * laravel-data validates a mapped property by its input name, while the form
 * uses the name it is stored with: turns the first into the second.
 */
final class StoredNames
{
    /**
     * @param  class-string<Data>  $class
     * @param  string  $path  The path of a rule, of a message or of an error: `links.0.href`.
     */
    public static function path(string $class, string $path): string
    {
        $segments = explode('.', $path);

        foreach ($segments as $index => $segment) {
            if ($segment === '*' || ctype_digit($segment)) {
                continue;
            }

            $property = app(DataConfig::class)->getDataClass($class)->properties
                ->first(fn ($property): bool => ($property->inputMappedName ?? $property->name) === $segment);

            if ($property === null) {
                break;
            }

            $segments[$index] = $property->outputMappedName ?? $property->name;

            if ($property->type->dataClass === null) {
                break;
            }

            $class = $property->type->dataClass;
        }

        return implode('.', $segments);
    }
}
