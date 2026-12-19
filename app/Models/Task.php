<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'todo_list_id',
        'title',
        'goal',
        'parent_id',
        'notes',
        'url',
        'note_entries',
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
            'note_entries' => 'array',
            'is_project' => 'boolean',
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

    public function noteEntries(): array
    {
        // Present pre-upgrade notes as one editable entry until first save.
        return $this->note_entries ?? ($this->notes === null ? [] : [['title' => 'Notes', 'body' => $this->notes]]);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function scopeWithProgress(Builder $query): void
    {
        $query->withCount([
            'subtasks' => fn ($q) => $q->visible(),
            'subtasks as done_count' => fn ($q) => $q->visible()->whereNotNull('completed_at'),
        ]);
    }

    public function containerUrl(): string
    {
        return $this->parent_id ? route('projects.show', $this->parent_id) : route('lists.show', $this->todo_list_id);
    }

    public function taskUrl(): string
    {
        return $this->is_project ? route('projects.show', $this) : $this->containerUrl().'#task-'.$this->id;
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
