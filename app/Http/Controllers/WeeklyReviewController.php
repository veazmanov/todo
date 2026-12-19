<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WeeklyReviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $now = now(Task::TIMEZONE);
        $start = $now->copy()->startOfDay()->subDays(6);
        $open = $user->tasks()->visible()->whereNull('completed_at');

        $sections = [
            'Completed' => $user->tasks()->visible()
                ->whereBetween('completed_at', [$start->copy()->utc(), $now->copy()->utc()])
                ->latest('completed_at'),
            'Inbox' => $user->inbox()->openTasks()->where('is_project', false),
            'Projects' => (clone $open)->where('is_project', true)
                ->whereDoesntHave('subtasks', fn ($query) => $query->whereNull('completed_at'))
                ->oldest('tasks.updated_at'),
            'Stale tasks' => (clone $open)->where('is_project', false)
                ->where('tasks.updated_at', '<', $now->copy()->subDays(30)->utc())
                ->where(fn ($q) => $q->whereNull('remind_on')->orWhere('remind_on', '<', $now->copy()->subDays(30)->toDateString()))
                ->oldest('tasks.updated_at'),
        ];

        return view('lists.review', [
            'period' => $start->format('j M').' – '.$now->format('j M Y'),
            'sections' => collect($sections)->map(fn ($query, $name) => $query->with('list')
                ->paginate(10, ['tasks.*'], str($name)->slug()->toString())->withQueryString()),
        ]);
    }
}
