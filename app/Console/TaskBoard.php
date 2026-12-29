<?php

namespace App\Console;

use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class TaskBoard
{
    public function __construct(private User $user) {}

    public function planning(string $key): TodoList
    {
        return $this->user->planningList($key);
    }

    public function rows(?TodoList $list): Collection
    {
        if (! $list) {
            return $this->user->todoLists()->projects()->whereNull('finished_at')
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

    public function add(TodoList $list, string $title): void
    {
        DB::transaction(function () use ($list, $title) {
            $list = $this->ownedList($list);
            $list->tasks()->create([
                'title' => $this->title($title),
                'position' => $list->positionForNewTask(),
            ]);
        });
    }

    private function title(string $title): string
    {
        return Validator::make(['title' => trim($title)], ['title' => 'required|string|max:255'])->validate()['title'];
    }

    public function rename(Task $task, string $title): void
    {
        $this->change($task, fn (Task $current) => $current->update(['title' => $this->title($title)]));
    }

    public function move(Task $task, string $destination): string
    {
        $this->change($task, function (Task $current) use ($destination) {
            if ($current->parent_id || ! in_array($destination, [...array_keys(TodoList::PLANNING), 'maybe'], true)) {
                throw new RuntimeException('Invalid task move.');
            }

            $list = $this->planning($destination === 'maybe' ? 'today' : $destination);
            $current->moveTo($list, $current->project);
            if ($list->system_key === 'today') {
                $current->maybe_on = $destination === 'maybe' ? Task::today() : null;
                if ($current->isDirty('maybe_on')) {
                    $current->save();
                }
            }
        });

        return match ($destination) {
            'maybe' => 'Maybe',
            'inbox' => $task->project_id ? 'Not planned' : 'Inbox',
            default => TodoList::PLANNING[$destination],
        };
    }

    public function complete(Task $task): void
    {
        $this->change($task, fn (Task $current) => $current->toggleCompletion());
    }

    public function saveNote(Task $task, int $index, string $body): void
    {
        Validator::make(['body' => $body], ['body' => 'string|max:20000'])->validate();
        $this->change($task, function (Task $current) use ($index, $body) {
            $entries = $current->noteEntries() ?: [['title' => 'Notes']];
            if (! isset($entries[$index])) {
                throw new RuntimeException('Note missing.');
            }
            $entries[$index]['body'] = $body;
            $current->update(['note_entries' => $entries, 'notes' => null]);
        });
    }

    private function change(Task $shown, callable $save): void
    {
        DB::transaction(function () use ($shown, $save) {
            $current = $this->user->tasks()->whereNull('completed_at')->lockForUpdate()->findOrFail($shown->id);
            // SQLite timestamps have second precision. Compare the actual fields too.
            if (array_diff_assoc($current->getRawOriginal(), $shown->getRawOriginal() + ['laravel_through_key' => $this->user->id])) {
                throw new RuntimeException('Task changed. Refresh and retry.');
            }
            $save($current);
        });
    }
}
