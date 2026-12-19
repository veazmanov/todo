<?php

namespace App\View\Components;

use App\Models\TodoList;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(
        public $lists = null,
        public $activeList = null,
    ) {
        $user = auth()->user();
        $this->inbox = $user->inbox()->loadCount('openTasks');
        $this->lists ??= $user->todoLists()->whereNull('system_key')
            ->withCount('openTasks')->orderBy('position')->get();
    }

    public TodoList $inbox;

    public function render(): View
    {
        return view('layouts.app');
    }
}
