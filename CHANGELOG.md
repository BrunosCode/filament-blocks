# Changelog

All notable changes to `filament-blocks` will be documented in this file.

## v0.1.0 - 2026-12-29

First release.

- Filament forms generated from the laravel-blocks classes, with one tab per locale for `#[Translatable]` properties.
- `BlocksBuilder`: the blocks inside the form of their record, saved together with it, with copies of the files of duplicated blocks, restore of the deleted ones and a warning on changes by somebody else.
- Fields that a custom form does not show keep their stored value; required translated fields are required only in the fallback locale; mapped properties are supported; arrays with string keys are refused by the generated form and kept by a custom one.
- `BlocksRelationManager`: sortable list of blocks, with one form per block type.
- `#[Field]`, `#[RichText]` and `#[Media]` attributes.
- `#[RichText]` sanitizes the HTML with Filament's sanitizer.
- `ConfiguresFilamentFields` to adjust the generated fields and `HasFilamentSchema` to replace the form.
- English and Italian translations.
- `filament-blocks-development` skill for Laravel Boost.

Requires PHP 8.3+, Laravel 12 or 13 and Filament 5. The API may change before `1.0`.
