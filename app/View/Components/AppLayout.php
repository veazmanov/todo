<?php

namespace App\View\Components;

use App\Enums\PlanningDestination;
use App\Models\TodoList;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(
        public $lists = null,
        public $activeList = null,
    ) {
        $user = auth()->user();
        $this->due = $user->tasks()->due()->with('list')->orderBy('remind_on')->get(['tasks.id', 'tasks.title', 'tasks.todo_list_id', 'tasks.parent_id']);
        $existing = $user->todoLists()->whereNotNull('system_key')->withCount('openTasks')->get()->keyBy('system_key');
        $this->planning = collect(PlanningDestination::lists())->mapWithKeys(fn (PlanningDestination $list) => [
            $list->value => $existing->get($list->value) ?? $user->planningList($list)->loadCount('openTasks'),
        ]);
        $this->inbox = $this->planning[PlanningDestination::Inbox->value];
        $this->lists ??= $user->todoLists()->projects()->whereNull('finished_at')
            ->withCount('openProjectTasks')->orderBy('position')->get();
    }

    public Collection $planning;

    public Collection $due;

    public TodoList $inbox;

    public function render(): View
    {
        return view('layouts.app');
    }
}
