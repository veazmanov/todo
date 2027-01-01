<?php

namespace App\Console\Terminal;

use App\Actions\CreateProject;
use App\Actions\CreateTask;
use App\Actions\MoveTask;
use App\Actions\ReorderRows;
use App\Actions\SaveTask;
use App\Actions\ToggleTaskCompletion;
use App\Enums\PlanningDestination;
use App\Exceptions\InvalidTaskMoveException;
use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TaskBoard
{
    private ?\Closure $undo = null;

    /** @var array{title: string, note_entries: array, project_id: ?int}|null */
    private ?array $register = null;

    public function __construct(
        private User $user,
        private CreateTask $create = new CreateTask,
        private SaveTask $save = new SaveTask,
        private MoveTask $move = new MoveTask,
        private ToggleTaskCompletion $toggle = new ToggleTaskCompletion,
    ) {}

    public function planning(PlanningDestination $key): TodoList
    {
        return $this->user->planningList($key);
    }

    public function rows(?TodoList $list, bool $archive = false): Collection
    {
        if (! $list) {
            return $this->user->todoLists()->projects()->whereNull('finished_at', 'and', $archive)
                ->withCount('openProjectTasks')->orderBy('position')->get();
        }

        $list = $this->ownedList($list);
        if (! $list->system_key) {
            $list->load(['openProjectTasks' => fn ($query) => $query->withProgress()->with('list')]);

            return $list->pressingTasks();
        }

        return $list->openTasks()->withProgress()->with('project')->get()
            ->sortBy(fn (Task $task) => (bool) $task->maybe_on)->values();
    }

    private function ownedList(TodoList $list): TodoList
    {
        return $this->user->todoLists()->whereNull('finished_at')->findOrFail($list->id);
    }

    private function planningRows(TodoList $list, Collection $shown): Collection
    {
        if (! $list->system_key) {
            throw new InvalidTaskMoveException('Reordering requires a planning list.');
        }
        $rows = $list->openTasks()->lockForUpdate()->get()->sortBy(fn ($task) => (bool) $task->maybe_on)->keyBy('id');
        if ($rows->keys()->all() !== $shown->pluck('id')->all()
            || $rows->pluck('maybe_on')->all() !== $shown->pluck('maybe_on')->all()) {
            throw new TaskChangedException('List changed. Review the refreshed order and try again.');
        }

        return $rows;
    }

    public function reorder(TodoList $list, Collection $shown, int $cursor, int $step): void
    {
        $other = $cursor + $step;
        if (! isset($shown[$cursor], $shown[$other]) || abs($step) !== 1) {
            return;
        }
        if ((bool) $shown[$cursor]->maybe_on !== (bool) $shown[$other]->maybe_on) {
            throw new InvalidTaskMoveException('Use sm or st to switch sections.');
        }
        $this->undo = DB::transaction(function () use ($list, $shown, $cursor, $other) {
            $rows = $this->planningRows($this->ownedList($list), $shown);
            $pair = $rows->only([$shown[$cursor]->id, $shown[$other]->id]);
            (new ReorderRows)($pair, $pair->keys()->reverse()->values()->all());
            $after = $rows->get($shown[$cursor]->id);
            $neighbor = $rows->get($shown[$other]->id);

            return function () use ($after, $neighbor) {
                $task = $after->currentForUpdate($this->user);
                $other = $neighbor->currentForUpdate($this->user);
                (new ReorderRows)(collect([$task, $other])->keyBy('id'), collect([$task, $other])->sortByDesc('position')->pluck('id')->all());

                return $task;
            };
        });
    }

    public function insert(TodoList $list, Collection $shown, int $cursor, bool $above, string $title): Task
    {
        return $this->place($list, $shown, $cursor, $above, ['title' => $this->title($title)]);
    }

    public function yank(Task $task): void
    {
        $this->register = ['title' => $task->title, 'note_entries' => $task->noteEntries(), 'project_id' => $task->project_id];
    }

    /** Paste the yanked title and notes. Reminders and subtasks are not copied. */
    public function put(TodoList $list, Collection $shown, int $cursor, bool $above): ?Task
    {
        if (! $this->register) {
            return null;
        }
        ['project_id' => $projectId, 'title' => $title, 'note_entries' => $notes] = $this->register;
        // Inbox tasks have no project, so pasting there leaves the link behind.
        $project = $projectId && $list->system_key && ! $list->isInbox() ? $this->user->openProjects()->find($projectId) : null;

        return $this->place($list, $shown, $cursor, $above, ['title' => $title, 'note_entries' => $notes], $project);
    }

    private function place(TodoList $list, Collection $shown, int $cursor, bool $above, array $fields, ?TodoList $project = null): Task
    {
        $created = DB::transaction(function () use ($list, $shown, $cursor, $above, $fields, $project) {
            $list = $this->ownedList($list);
            if (! $list->system_key) {
                // Projects are ordered by urgency, independent of the selected task.
                return ($this->create)($list, $fields)->refresh();
            }
            $rows = $this->planningRows($list, $shown);
            $anchor = $shown->get($cursor);
            $maybe = (bool) $anchor?->maybe_on;
            $section = $rows->filter(fn ($row) => (bool) $row->maybe_on === $maybe);
            $ids = $section->keys()->all();
            $offset = $anchor ? array_search($anchor->id, $ids, true) + ($above ? 0 : 1) : 0;
            $task = ($this->create)($list, $fields, project: $project, maybe: $maybe);
            array_splice($ids, $offset, 0, [$task->id]);
            // This Week shifts existing positions when creating at the top.
            $current = $list->openTasks()->whereIn('id', $ids)->get()->keyBy('id');
            (new ReorderRows)($current, $ids);

            return $task->refresh();
        });

        return $this->undoableCreation($created);
    }

    private function undoableCreation(Task $created): Task
    {
        $this->undo = function () use ($created) {
            $task = $created->currentForUpdate($this->user);
            if ($task->subtasks()->exists()) {
                throw new TaskChangedException('Cannot undo creation of a task with subtasks.');
            }
            $task->delete();

            return $task;
        };

        return $created;
    }

    public function add(TodoList $list, string $title): void
    {
        ($this->create)($this->ownedList($list), ['title' => $this->title($title)]);
    }

    public function addSubtask(Task $parent, string $title): Task
    {
        return DB::transaction(function () use ($parent, $title) {
            $current = $parent->currentForUpdate($this->user);

            return ($this->create)($current->list, ['title' => $this->title($title)], parent: $current);
        });
    }

    public function toggleSubtask(Task $parent, Task $child): void
    {
        $this->changeSubtask($parent, $child, $this->toggle);
    }

    public function renameSubtask(Task $parent, Task $child, string $title): void
    {
        $this->changeSubtask($parent, $child, fn (Task $task) => ($this->save)($task, ['title' => $this->title($title)]));
    }

    private function changeSubtask(Task $parent, Task $child, callable $save): void
    {
        $this->change($parent, function (Task $current) use ($child, $save) {
            $task = $child->currentForUpdate($this->user, allowCompleted: true);
            if ($task->parent_id !== $current->id) {
                throw new TaskUnavailableException('Subtask no longer belongs to this task.');
            }
            $save($task);
        });
    }

    private function title(string $title): string
    {
        return Validator::make(['title' => trim($title)], ['title' => 'required|string|max:255'])->validate()['title'];
    }

    public function rename(Task $task, string $title): void
    {
        $this->undo = DB::transaction(function () use ($task, $title) {
            $current = $task->currentForUpdate($this->user);
            ($this->save)($current, ['title' => $this->title($title)]);

            return function () use ($task, $current) {
                $checked = $current->currentForUpdate($this->user);
                ($this->save)($checked, ['title' => $task->title]);

                return $checked;
            };
        });
    }

    public function toggleArchive(TodoList $shown): void
    {
        DB::transaction(function () use ($shown) {
            $project = $this->user->todoLists()->projects()->lockForUpdate()->findOrFail($shown->id);
            if ($project->getRawOriginal('finished_at') !== $shown->getRawOriginal('finished_at')) {
                throw new TaskChangedException('Project changed. Review the refreshed list.');
            }
            if ($project->finished_at && $this->projects()->contains(fn ($row) => mb_strtolower($row->name) === mb_strtolower($project->name))) {
                throw ValidationException::withMessages(['name' => 'An open project already has that name.']);
            }
            $project->update(['finished_at' => $project->finished_at ? null : now()]);
        });
    }

    public function createProject(string $name): TodoList
    {
        $name = trim($name);
        Validator::make(compact('name'), ['name' => ['required', 'string', 'max:255', 'not_regex:/\p{Cc}/u']])->validate();
        if ($this->projects()->contains(fn ($project) => mb_strtolower($project->name) === mb_strtolower($name))) {
            throw ValidationException::withMessages(['name' => 'An open project already has that name.']);
        }

        return (new CreateProject)($this->user, compact('name'));
    }

    public function projects(): Collection
    {
        return $this->user->openProjects()->orderBy('name')->get(['id', 'name']);
    }

    public function link(Task $shown, ?int $projectId): void
    {
        $this->change($shown, function (Task $task) use ($projectId) {
            if ($task->parent_id) {
                throw new InvalidTaskMoveException('Link the parent task to change its project.');
            }
            $project = null;
            if ($projectId !== null) {
                $project = $this->user->openProjects()->find($projectId)
                    ?? throw new InvalidTaskMoveException('Project unavailable. Choose another project.');
            }
            $task->assignProject($project);
        });
    }

    public function move(Task $task, PlanningDestination $destination): string
    {
        ($this->move)($this->user, $task, $destination);

        return $destination->label((bool) $task->project_id);
    }

    public function complete(Task $task): void
    {
        $this->remember($task, dismiss: false);
    }

    public function dismiss(Task $task, bool $confirmed = false): void
    {
        $this->remember($task, dismiss: true, confirmed: $confirmed);
    }

    private function remember(Task $shown, bool $dismiss, bool $confirmed = false): void
    {
        $this->undo = DB::transaction(function () use ($shown, $dismiss, $confirmed) {
            $task = $shown->currentForUpdate($this->user);
            $before = null;
            $descendants = [];
            if ($dismiss) {
                if (! $confirmed && $task->subtasks()->exists()) {
                    throw new TaskChangedException('Task has subtasks. Review and confirm dismissal.');
                }
                $descendants = $task->dismiss();
            } else {
                $before = $task->completionState();
                ($this->toggle)($task);
            }

            $after = $task->refresh();

            return function () use ($after, $before, $descendants) {
                $task = Task::withTrashed()->whereHas('list', fn ($query) => $query->whereBelongsTo($this->user))->lockForUpdate()->find($after->id);
                if (! $task || $task->getRawOriginal() !== $after->getRawOriginal()) {
                    throw new TaskChangedException('Cannot undo. The task changed or is no longer available.');
                }
                if ($before !== null) {
                    $task->restoreCompletion($before);
                } else {
                    $task->undismiss($descendants);
                }

                return $task;
            };
        });
    }

    public function undo(): ?Task
    {
        if (! $this->undo) {
            return null;
        }

        $restored = DB::transaction($this->undo);
        $this->undo = null;

        return $restored;
    }

    public function reschedule(Task $task, string $date): void
    {
        Validator::make(compact('date'), ['date' => Task::reminderDateRules()])->validate();
        $this->change($task, function (Task $current) use ($date) {
            if (! $current->remind_on) {
                throw new TaskUnavailableException('Reminder no longer available.');
            }
            ($this->save)($current, ['remind_on' => $date]);
        });
    }

    public function saveNote(Task $task, int $index, string $body): void
    {
        Validator::make(['body' => $body], ['body' => 'string|max:20000'])->validate();
        $this->change($task, function (Task $current) use ($index, $body) {
            $entries = $current->noteEntries() ?: [['title' => 'Notes']];
            if (! isset($entries[$index])) {
                throw new TaskUnavailableException('Note is no longer available.');
            }
            $entries[$index]['body'] = $body;
            ($this->save)($current, ['note_entries' => $entries]);
        });
    }

    private function change(Task $shown, callable $save): void
    {
        DB::transaction(fn () => $save($shown->currentForUpdate($this->user)));
    }
}
