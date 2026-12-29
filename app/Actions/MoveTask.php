<?php

namespace App\Actions;

use App\Enums\PlanningDestination;
use App\Exceptions\InvalidTaskMoveException;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MoveTask
{
    public function __invoke(User $user, Task $shown, PlanningDestination $destination): Task
    {
        return DB::transaction(function () use ($user, $shown, $destination) {
            $task = $shown->currentForUpdate($user);
            if ($task->parent_id) {
                throw new InvalidTaskMoveException('Move the parent task to move its subtasks.');
            }

            $list = $destination->list();
            if ($task->list->system_key !== $list->value) {
                $task->moveTo($user->planningList($list), $task->project);
            }
            if ($list === PlanningDestination::Today) {
                $task->maybe_on = $destination === PlanningDestination::Maybe ? Task::today() : null;
                if ($task->isDirty('maybe_on')) {
                    $task->save();
                }
            }

            return $task;
        });
    }
}
