<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Idea extends Model
{
    protected $fillable = ['title', 'notes', 'tags'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'archived_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TodoList::class, 'project_id');
    }
}
