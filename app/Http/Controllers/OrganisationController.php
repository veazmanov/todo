<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TodoList;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrganisationController extends Controller
{
    public function order(Request $request, ?TodoList $list = null, ?Task $project = null): Response
    {
        abort_if($list && $list->user_id !== $request->user()->id, 404);
        abort_if($project && $project->todo_list_id !== $list?->id, 404);
        $ids = $request->validate([
            'moved_id' => ['sometimes', 'integer', 'min:1'],
            'ids' => ['required', 'array', 'list'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];

        $moved = $request->integer('moved_id');
        abort_if($moved && ($project || $list?->system_key !== 'today'), 422);

        DB::transaction(function () use ($request, $list, $project, $ids, $moved) {
            $query = $list ? $list->openTasks() : $request->user()->todoLists()->projects()->whereNull('finished_at');
            if ($list && $request->filled('in_project')) {
                // One group on a project page: reorder it within its list.
                $query->where('project_id', $request->integer('in_project'))->whereIn('id', $ids);
            } elseif ($project) {
                $query = $project->subtasks()->visible()->whereNull('completed_at');
            } elseif ($list?->system_key === 'today') {
                $maybe = $request->boolean('maybe');
                if ($moved) {
                    $task = $list->openTasks()->whereNull('maybe_on', 'and', ! $maybe)
                        ->lockForUpdate()->find($moved);
                    abort_unless($task, 409);
                    $task->maybe_on = $maybe ? Task::today() : null;
                    $task->save();
                }
                $query->whereNull('maybe_on', 'and', $maybe);
            }
            $rows = $query->lockForUpdate()->get()->keyBy('id');
            $requested = array_map('intval', $ids);
            sort($requested);
            abort_unless($rows->keys()->sort()->values()->all() === $requested, 409);

            // Preserve slots held by completed and scheduled tasks.
            $positions = $rows->pluck('position')->sort()->values();
            foreach ($ids as $index => $id) {
                $rows[(int) $id]->update(['position' => $positions[$index]]);
            }
        });

        return response()->noContent();
    }

    public function blocked(Request $request): View
    {
        $tasks = $request->user()->tasks()->with(['list', 'parent', 'project'])
            ->where('blocked', true)->whereNull('completed_at')
            ->orderByRaw('follow_up_on IS NULL')->orderBy('follow_up_on')->orderBy('tasks.id')
            ->paginate(40);

        return view('lists.blocked', ['tasks' => $tasks, 'today' => Task::today()]);
    }

    public function done(Request $request, string $period): View
    {
        $today = now(Task::TIMEZONE)->startOfDay();
        $start = $period === 'today' ? $today : $today->copy()->startOfWeek(CarbonInterface::MONDAY);
        $tasks = $request->user()->tasks()->with(['list', 'parent', 'project'])
            ->where('completed_at', '>=', $start->copy()->utc())
            ->latest('completed_at')->get();

        return view('lists.done', [
            'finishedProjects' => $request->user()->todoLists()->projects()
                ->where('finished_at', '>=', $start->copy()->utc())->latest('finished_at')->get(),
            'title' => $period === 'today' ? 'Done today' : 'Done this week',
            'dates' => $period === 'today' ? $today->format('l, j F') : $start->format('j M').' – '.$today->format('j M Y'),
            'total' => $tasks->count(),
            'days' => $tasks->groupBy(fn (Task $task) => $task->completed_at->timezone(Task::TIMEZONE)->format('l, j F')),
            'showDays' => $period !== 'today',
        ]);
    }

    public function scheduled(Request $request): View
    {
        $tasks = $request->user()->tasks()->with(['list', 'parent', 'project'])->whereNull('completed_at')
            ->where('remind_on', '>', Task::today())->orderBy('remind_on')->paginate(40);

        return view('lists.results', ['tasks' => $tasks, 'scheduled' => true]);
    }

    public function search(Request $request): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:500']]);
        $term = trim((string) $request->input('q'));
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $tasks = $request->user()->tasks()->visible()->with(['list', 'parent', 'project']);
        if ($term !== '') {
            $tasks->where(function ($q) use ($pattern) {
                $q->whereRaw("tasks.title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("tasks.notes LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("todo_lists.name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('project', fn ($project) => $project->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereRaw("tasks.url LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("EXISTS (SELECT 1 FROM json_each(tasks.note_entries) AS entry
                        WHERE json_extract(entry.value, '$.title') LIKE ? ESCAPE '!'
                        OR json_extract(entry.value, '$.body') LIKE ? ESCAPE '!')", [$pattern, $pattern]);
            });
        }

        return view('lists.results', [
            'scheduled' => false,
            'matches' => $term === '' ? collect() : $request->user()->todoLists()->where(fn ($q) => $q
                ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("goal LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("url LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("EXISTS (SELECT 1 FROM json_each(todo_lists.note_entries) AS entry
                    WHERE json_extract(entry.value, '$.title') LIKE ? ESCAPE '!'
                    OR json_extract(entry.value, '$.body') LIKE ? ESCAPE '!')", [$pattern, $pattern]))->get(),
            'tasks' => $tasks->latest('tasks.updated_at')->paginate(40)->withQueryString(),
        ]);
    }
}
