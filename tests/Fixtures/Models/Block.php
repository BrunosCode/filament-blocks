<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Models;

use BrunosCode\Blocks\Models\Block as BaseBlock;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Block extends BaseBlock implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
    }
}
