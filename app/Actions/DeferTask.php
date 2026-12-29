<?php

namespace App\Actions;

use App\Models\Task;

class DeferTask
{
    public function __invoke(Task $task): void
    {
        $task->remind_on = now(Task::TIMEZONE)->addWeeks(2)->toDateString();
        $task->reminder_sent_at = null;
        $task->maybe_on = null;
        $task->save();
    }
}
