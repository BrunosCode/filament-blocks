<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    /**
     * @return Attribute<string, never>
     */
    protected function adminLabel(): Attribute
    {
        return Attribute::get(fn (): string => "{$this->name} ({$this->year})");
    }
}
