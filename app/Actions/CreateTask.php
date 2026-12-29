<?php

namespace App\Actions;

use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Support\Facades\DB;

class CreateTask
{
    public function __construct(private SaveTask $save = new SaveTask) {}

    public function __invoke(TodoList $list, array $fields, ?Task $parent = null, ?TodoList $project = null, bool $maybe = false, array $newSubtasks = []): Task
    {
        return DB::transaction(function () use ($list, $fields, $parent, $project, $maybe, $newSubtasks) {
            // Unplanned project tasks live in the project, not in the Inbox.
            $destination = ! $parent && $project && $list->isInbox() ? $project : $list;
            $task = $destination->tasks()->make([
                'position' => $parent ? ($parent->subtasks()->max('position') ?? -1) + 1 : $destination->positionForNewTask(),
                'parent_id' => $parent?->id,
                'project_id' => $parent ? $parent->project_id : $project?->id,
            ]);
            if (! $parent && $list->system_key === 'today' && $maybe) {
                $task->maybe_on = Task::today();
            }

            ($this->save)($task, $fields, newSubtasks: $newSubtasks);

            return $task;
        });
    }
}
