<?php

namespace App\Actions;

use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MoveTask
{
    public static function destinations(): array
    {
        return [...array_keys(TodoList::PLANNING), 'maybe'];
    }

    public function __invoke(User $user, Task $task, string $destination): void
    {
        if ($task->list->user_id !== $user->id || $task->parent_id || $task->isComplete() || ! in_array($destination, self::destinations(), true)) {
            throw new RuntimeException('Invalid task move.');
        }

        DB::transaction(function () use ($user, $task, $destination) {
            $key = $destination === 'maybe' ? 'today' : $destination;
            if ($task->list->system_key !== $key) {
                $task->moveTo($user->planningList($key), $task->project);
            }
            if ($key === 'today') {
                $task->maybe_on = $destination === 'maybe' ? Task::today() : null;
                if ($task->isDirty('maybe_on')) {
                    $task->save();
                }
            }
        });
    }
}
