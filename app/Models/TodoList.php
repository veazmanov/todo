<?php

namespace App\Models;

use App\Enums\PlanningDestination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class TodoList extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'position',
        'system_key',
        'goal',
        'url',
        'note_entries',
        'is_active',
        'finished_at',
        'type',
    ];

    protected function casts(): array
    {
        return [
            'note_entries' => 'array',
            'is_active' => 'boolean',
            'finished_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public const TYPES = ['standard' => 'Project', 'essay' => 'Essay'];

    /** Tasks every new essay starts with. The draft itself lives elsewhere. */
    public const ESSAY_STEPS = [
        'Pick an angle',
        'Gather sources',
        'Outline',
        'Write first draft',
        'Revise',
        'Proofread and submit',
    ];

    /** Remember that the user opened or worked in this project. */
    public static function markUsed(?int $projectId): void
    {
        if ($projectId) {
            self::whereKey($projectId)->toBase()->update(['last_used_at' => now()]);
        }
    }

    public function isEssay(): bool
    {
        return $this->type === 'essay';
    }

    public function pageUrl(): string
    {
        return $this->system_key && ! $this->isInbox()
            ? route('planning', $this->system_key)
            : route('lists.show', $this);
    }

    public function isToday(): bool
    {
        return $this->system_key === PlanningDestination::Today->value;
    }

    public function isInbox(): bool
    {
        return $this->system_key === PlanningDestination::Inbox->value;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('position');
    }

    /** Position for a task entering this list: top of This Week, end of any other. */
    public function positionForNewTask(): int
    {
        $tasks = Task::withTrashed()->where('todo_list_id', $this->id)->whereNull('parent_id');
        if ($this->system_key !== PlanningDestination::ThisWeek->value) {
            return ($tasks->max('position') ?? -1) + 1;
        }
        // Via the base query, so making room does not count as editing the tasks.
        $tasks->toBase()->increment('position');

        return 0;
    }

    public function openTasks(): HasMany
    {
        return $this->tasks()->whereNull('parent_id')->visible()->whereNull('completed_at');
    }

    /** Every top-level task of this project, wherever it is planned. */
    public function projectTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'project_id')->whereNull('parent_id')->visible()->orderBy('position');
    }

    public function openProjectTasks(): HasMany
    {
        return $this->projectTasks()->whereNull('completed_at');
    }

    public function completedProjectTasks(): HasMany
    {
        return $this->projectTasks()->whereNotNull('completed_at');
    }

    public function scopeProjects(Builder $query): void
    {
        $query->whereNull('system_key');
    }

    /**
     * Open tasks by urgency: planned first, then manual order, blocked last.
     *
     * @return Collection<int, Task>
     */
    public function pressingTasks(): Collection
    {
        return $this->openProjectTasks
            ->sortBy(fn (Task $task) => [array_search($this->urgency($task), self::URGENCY), $task->position, $task->id])
            ->values();
    }

    /** The pinned next step, or the most pressing task that is neither blocked nor deferred indefinitely. */
    public function nextStep(): ?Task
    {
        $tasks = $this->pressingTasks();

        return $tasks->firstWhere('is_next_step', true) ?? $tasks->first(fn (Task $task) => ! $task->blocked && $task->list->system_key !== PlanningDestination::Someday->value);
    }

    public const URGENCY = ['Today', 'This Week', 'Not planned', 'Someday/Maybe', 'Blocked'];

    public function urgency(Task $task): string
    {
        return $task->blocked ? 'Blocked' : (PlanningDestination::tryFrom($task->list->system_key ?? '')?->label() ?? 'Not planned');
    }

    public function completedTasks(): HasMany
    {
        return $this->tasks()->whereNull('parent_id')->visible()->whereNotNull('completed_at');
    }
}
