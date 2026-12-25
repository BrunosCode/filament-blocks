<?php

namespace BrunosCode\FilamentBlocks\State;

use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Copies a file into a new Livewire upload, so that it no longer depends on
 * the original and is stored like any other upload when the form is saved.
 */
final class TemporaryCopy
{
    /**
     * Null when the original cannot be read.
     */
    public static function of(Media|TemporaryUploadedFile $file): ?TemporaryUploadedFile
    {
        try {
            $stream = $file instanceof Media ? $file->stream() : $file->readStream();
        } catch (Throwable) {
            return null;
        }

        if (! is_resource($stream)) {
            return null;
        }

        $original = $file instanceof Media ? $file->file_name : $file->getClientOriginalName();
        $name = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded(new UploadedFile(__FILE__, $original, test: true));

        $isStored = FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($name, false), $stream);

        return $isStored ? TemporaryUploadedFile::createFromLivewire($name) : null;
    }
}
