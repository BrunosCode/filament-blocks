<?php

namespace BrunosCode\FilamentBlocks\Casts;

use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Cleans HTML with the sanitizer of Filament: scripts, event handlers and
 * `javascript:` links are removed. Applied by #[RichText].
 */
final class SanitizedHtmlCast implements Cast
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): mixed
    {
        return is_string($value) ? self::sanitize($value) : $value;
    }

    public static function sanitize(string $html): string
    {
        return app(HtmlSanitizerInterface::class)->sanitize($html);
    }
}
