# Changelog

All notable changes to `filament-blocks` will be documented in this file.

## Unreleased

- Filament forms generated from the laravel-blocks classes, with one tab per locale for `#[Translatable]` properties.
- `BlocksBuilder`: the blocks inside the form of their record, saved together with it, with copies of the files of duplicated blocks, restore of the deleted ones and a warning on changes by somebody else.
- `BlocksRelationManager`: sortable list of blocks, with one form per block type.
- `#[Field]`, `#[RichText]` and `#[Media]` attributes.
- `#[RichText]` sanitizes the HTML with Filament's sanitizer.
- `ConfiguresFilamentFields` to adjust the generated fields and `HasFilamentSchema` to replace the form.
- English and Italian translations.
- `filament-blocks-development` skill for Laravel Boost.
