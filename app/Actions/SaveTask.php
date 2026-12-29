<?php

namespace App\Actions;

use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Support\Facades\DB;

class SaveTask
{
    /** @param list<string> $newSubtasks */
    public function __invoke(Task $task, array $fields, ?TodoList $destination = null, ?TodoList $project = null, array $newSubtasks = []): void
    {
        DB::transaction(function () use ($task, $fields, $destination, $project, $newSubtasks) {
            if (isset($fields['note_entries'])) {
                $fields['notes'] = null;
            }
            $task->fill($fields);
            if ($task->isDirty('remind_on')) {
                $task->reminder_sent_at = null;
            }

            if ($destination) {
                $task->moveTo($destination, $project);
            } else {
                $task->save();
            }

            if ($newSubtasks) {
                $position = ($task->subtasks()->max('position') ?? -1) + 1;
                foreach ($newSubtasks as $title) {
                    $task->subtasks()->create([
                        'title' => $title,
                        'todo_list_id' => $task->todo_list_id,
                        'project_id' => $task->project_id,
                        'position' => $position++,
                    ]);
                }
            }
        });
    }
}
