<?php

namespace App\Actions;

use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateProject
{
    public function __invoke(User $user, array $validated): TodoList
    {
        $nextPosition = ($user->todoLists()->max('position') ?? -1) + 1;

        return DB::transaction(function () use ($user, $validated, $nextPosition) {
            $list = $user->todoLists()->create([...$validated, 'position' => $nextPosition]);
            if ($list->isEssay()) {
                foreach (TodoList::ESSAY_STEPS as $position => $title) {
                    $list->tasks()->create(compact('title', 'position'));
                }
            }

            return $list;
        });
    }
}
