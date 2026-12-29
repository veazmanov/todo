<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommonplaceEntry extends Model
{
    protected $fillable = ['kind', 'body', 'author', 'source', 'commentary', 'tags'];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }
}
