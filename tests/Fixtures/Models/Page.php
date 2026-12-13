<?php

namespace BrunosCode\FilamentBlocks\Tests\Fixtures\Models;

use BrunosCode\Blocks\Concerns\HasBlocks;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasBlocks;

    protected $guarded = [];
}
