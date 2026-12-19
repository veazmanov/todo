<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'todo_list_id',
        'title',
        'notes',
        'completed_at',
        'position',
        'tags',
        'remind_on',
        'email_reminder',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'tags' => 'array',
            'email_reminder' => 'boolean',
        ];
    }

    public const TIMEZONE = 'Europe/Amsterdam';

    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('remind_on')->orWhere('remind_on', '<=', self::today()));
    }

    public function scopeDue(Builder $query): void
    {
        $query->whereNull('completed_at')->where('remind_on', '<=', self::today());
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(TodoList::class, 'todo_list_id');
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }
}
