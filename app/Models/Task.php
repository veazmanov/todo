<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'todo_list_id',
        'title',
        'goal',
        'parent_id',
        'blocked',
        'blocked_reason',
        'follow_up_on',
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
            'blocked' => 'boolean',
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
        $query->withExists('subtasks')->withCount([
            'subtasks' => fn ($q) => $q->visible(),
            'subtasks as done_count' => fn ($q) => $q->visible()->whereNotNull('completed_at'),
        ]);
    }

    public function moveTo(TodoList $destination): void
    {
        DB::transaction(function () use ($destination) {
            if ($destination->id !== $this->todo_list_id) {
                $this->maybe_on = null;
                $this->parent_id = null;
                $this->list()->associate($destination);
                $this->position = ($destination->tasks()->whereNull('parent_id')->max('position') ?? -1) + 1;
            }

            if ($this->exists && $this->isDirty('todo_list_id')) {
                // Move one level at a time, keeping each subtree together.
                $parents = [$this->id];
                while ($parents) {
                    $children = self::where('todo_list_id', $this->getOriginal('todo_list_id'))
                        ->whereIn('parent_id', $parents);
                    $parents = (clone $children)->pluck('id')->all();
                    $children->update(['todo_list_id' => $this->todo_list_id]);
                }
            }
            $this->save();
        });
    }

    public function containerUrl(): string
    {
        return $this->parent_id ? $this->parent->taskUrl() : $this->list->pageUrl();
    }

    public function taskUrl(): string
    {
        return route($this->is_project ? 'projects.show' : 'tasks.show', $this);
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
