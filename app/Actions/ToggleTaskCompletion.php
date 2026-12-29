<?php

namespace App\Actions;

use App\Models\Task;

class ToggleTaskCompletion
{
    public function __invoke(Task $task): void
    {
        if ($task->maybe_on && $task->maybe_on < Task::today()) {
            $task->maybe_on = null;
        }
        $task->is_next_step = false;
        $task->update([
            'blocked' => false,
            'blocked_reason' => null,
            'follow_up_on' => null,
            'completed_at' => $task->isComplete() ? null : now(),
        ]);
    }
}
