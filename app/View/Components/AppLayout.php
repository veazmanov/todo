<?php

namespace App\View\Components;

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
        $this->due = $user->tasks()->due()->with('list')->orderBy('remind_on')->get(['tasks.id', 'tasks.title', 'tasks.todo_list_id', 'tasks.parent_id', 'tasks.is_project']);
        $existing = $user->todoLists()->whereNotNull('system_key')->withCount('openTasks')->get()->keyBy('system_key');
        $this->planning = collect(TodoList::PLANNING)->map(fn ($name, $key) => $existing->get($key)
            ?? $user->planningList($key)->loadCount('openTasks'));
        $this->inbox = $this->planning['inbox'];
        $this->lists ??= $user->todoLists()->whereNull('system_key')
            ->withCount('openTasks')->orderBy('position')->get();
    }

    public Collection $planning;

    public Collection $due;

    public TodoList $inbox;

    public function render(): View
    {
        return view('layouts.app');
    }
}
