<?php

namespace App\Models;

use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'todo_list_id',
        'project_id',
        'title',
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
            'is_next_step' => 'boolean',
            'email_reminder' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A task stored directly in a project always belongs to it.
        static::saving(function (Task $task) {
            if ($task->isDirty('todo_list_id') && $task->list()->whereNull('system_key')->exists()) {
                $task->project_id = $task->todo_list_id;
            }
        });

        // Only the user's own work counts, not scheduled jobs or reordering.
        static::saved(function (Task $task) {
            $worked = $task->wasRecentlyCreated || array_diff(array_keys($task->getChanges()), ['position', 'updated_at']);
            if ($worked && auth()->hasUser()) {
                TodoList::markUsed($task->project_id);
            }
        });
        static::deleted(function (Task $task) {
            if (auth()->hasUser()) {
                TodoList::markUsed($task->project_id);
            }
        });
    }

    public const TIMEZONE = 'Europe/Amsterdam';

    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    /** @return list<string> */
    public static function reminderDateRules(): array
    {
        return ['date_format:Y-m-d', 'after_or_equal:'.self::today()];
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

    public function assignProject(?TodoList $project): void
    {
        $list = $this->list;
        $this->moveTo($list->system_key ? $list : ($project ?? $list->user->inbox()), $project);
    }

    /**
     * Plan a task without losing its project. A project task leaving the
     * plan goes back to its project instead of the Inbox.
     */
    public function moveTo(TodoList $destination, ?TodoList $project = null): void
    {
        if (! $destination->system_key) {
            $project = $destination;
        } elseif ($project && $destination->isInbox()) {
            $destination = $project;
        }

        DB::transaction(function () use ($destination, $project) {
            $projectChanged = $project?->id !== $this->project_id;
            if ($projectChanged) {
                $this->is_next_step = false;
                $this->project()->associate($project);
            }
            if ($destination->id !== $this->todo_list_id || ($projectChanged && $this->parent_id)) {
                $this->maybe_on = null;
                $this->parent_id = null;
                $this->list()->associate($destination);
                $this->position = $destination->positionForNewTask();
            }

            if ($this->exists && $this->isDirty(['todo_list_id', 'project_id'])) {
                // Move one level at a time, keeping each subtree together.
                $parents = [$this->id];
                while ($parents) {
                    $children = self::where('todo_list_id', $this->getOriginal('todo_list_id'))
                        ->whereIn('parent_id', $parents);
                    $parents = (clone $children)->pluck('id')->all();
                    $children->update(['todo_list_id' => $this->todo_list_id, 'project_id' => $this->project_id]);
                }
            }
            $this->save();
        });
    }

    public function completionState(): array
    {
        return $this->only(['maybe_on', 'is_next_step', 'blocked', 'blocked_reason', 'follow_up_on', 'completed_at']);
    }

    public function restoreCompletion(array $before): void
    {
        if ($before['is_next_step'] && self::where('project_id', $this->project_id)->where('is_next_step', true)->exists()) {
            $before['is_next_step'] = false;
        }
        $this->forceFill($before)->save();
    }

    /** Dismiss this task and everything under it, so it can still be restored. */
    public function dismiss(): array
    {
        return DB::transaction(function () {
            $dismissed = [];
            $this->delete();
            $parents = [$this->id];
            while ($parents) {
                $children = self::whereIn('parent_id', $parents);
                $parents = (clone $children)->pluck('id')->all();
                $children->update(['deleted_at' => $this->deleted_at]);
                array_push($dismissed, ...$parents);
            }

            return $dismissed;
        });
    }

    /** Bring back this task with the subtasks that were dismissed along with it. */
    public function undismiss(?array $descendants = null): void
    {
        DB::transaction(function () use ($descendants) {
            $dismissedAt = $this->deleted_at;
            if ($this->is_next_step && self::where('project_id', $this->project_id)->where('is_next_step', true)->exists()) {
                $this->is_next_step = false;
            }
            $this->restore();
            $parents = [$this->id];
            while ($parents) {
                $children = self::onlyTrashed()->whereIn('parent_id', $parents)->where('deleted_at', $dismissedAt);
                // Separate dismissals can share a second in SQLite.
                if ($descendants !== null) {
                    $children->whereIntegerInRaw('id', $descendants);
                }
                $parents = (clone $children)->pluck('id')->all();
                self::onlyTrashed()->whereIn('id', $parents)->update(['deleted_at' => null]);
            }
        });
    }

    /** Turn this task into a project whose direct subtasks become its tasks. */
    public function convertToProject(?string $goal): TodoList
    {
        return DB::transaction(function () use ($goal) {
            $user = $this->list->user;
            $notes = $this->noteEntries();
            if ($this->blocked) {
                $notes[] = ['title' => 'Blocked', 'body' => trim($this->blocked_reason.' '.$this->follow_up_on)];
            }
            if ($this->remind_on) {
                $notes[] = ['title' => 'Reminder', 'body' => $this->remind_on];
            }
            $project = $user->todoLists()->create([
                'name' => $this->title,
                'goal' => $goal,
                'url' => $this->url,
                'note_entries' => $notes,
                'position' => ($user->todoLists()->max('position') ?? -1) + 1,
            ]);
            foreach ($this->subtasks()->get() as $subtask) {
                $subtask->moveTo($project);
            }
            $this->forceDelete();

            return $project;
        });
    }

    public function containerUrl(): string
    {
        return $this->parent_id ? $this->parent->taskUrl() : $this->list->pageUrl();
    }

    public function taskUrl(): string
    {
        return route('tasks.show', $this);
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(TodoList::class, 'todo_list_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(TodoList::class, 'project_id');
    }

    /** Recheck a displayed task inside the caller's write transaction. */
    public function currentForUpdate(User $user, bool $allowCompleted = false): self
    {
        $current = $user->tasks()->lockForUpdate()->find($this->id);
        if (! $current) {
            throw new TaskUnavailableException('Task is no longer available.');
        }

        if (! $allowCompleted && $current->isComplete()) {
            throw new TaskUnavailableException('Task already completed. Reopen it before making changes.');
        }

        // Timestamps have second precision. Compare stored fields, ignoring query-only columns.
        $shown = $this->getRawOriginal();
        foreach ($current->getRawOriginal() as $field => $value) {
            if ($field !== 'laravel_through_key' && (! array_key_exists($field, $shown) || $shown[$field] !== $value)) {
                throw new TaskChangedException('Task changed elsewhere. Review the refreshed task and retry.');
            }
        }

        return $current;
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }
}
