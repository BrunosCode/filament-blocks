<?php

namespace BrunosCode\FilamentBlocks\Forms\Components;

use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Renderless;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Shows the files that are not saved yet too: those of a duplicated block are
 * already in the state when its field appears, and Filament would leave them out.
 */
class BlockMediaUpload extends SpatieMediaLibraryFileUpload
{
    /**
     * @return array<array-key, array<string, mixed>|null>|null
     */
    #[Exposed]
    #[Renderless]
    public function getUploadedFiles(): ?array
    {
        $files = parent::getUploadedFiles() ?? [];

        foreach ($this->getRawState() ?? [] as $key => $file) {
            if ($file instanceof TemporaryUploadedFile && $file->exists() && $file->isPreviewable()) {
                $files[$key] = [
                    'name' => $file->getClientOriginalName(),
                    'size' => $file->getSize(),
                    'type' => $file->getMimeType(),
                    'url' => $file->temporaryUrl(),
                ];
            }
        }

        return $files;
    }
}
