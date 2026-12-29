<?php

namespace App\Http\Controllers;

use App\Enums\PlanningDestination;
use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TodoListController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('planning', 'today');
    }

    /**
     * Every list at a glance, most recently active first. "Active" means the
     * newest task added; lists without tasks fall back to their own creation
     * date so a freshly created list still surfaces near the top.
     */
    public function overview(Request $request): View
    {
        $lists = $request->user()->todoLists()
            ->projects()
            ->withCount(['openProjectTasks', 'completedProjectTasks'])
            ->withMax('projectTasks as last_task_added_at', 'created_at')
            ->withCasts(['last_task_added_at' => 'datetime'])
            ->with(['openProjectTasks' => fn ($query) => $query->limit(3)])
            ->get()
            ->sortByDesc(fn (TodoList $list) => ($list->last_task_added_at ?? $list->created_at)->getTimestamp())
            ->values();

        return view('lists.overview', [
            'projects' => $lists,
        ]);
    }

    public function legacySomeday(Request $request): RedirectResponse
    {
        return redirect($request->user()->inbox()->pageUrl());
    }

    public function planning(Request $request, string $period): View
    {
        return $this->show($request, $request->user()->planningList(PlanningDestination::from($period)));
    }

    public function show(Request $request, TodoList $list): View
    {
        $this->authorizeList($request, $list);

        if (! $list->system_key) {
            return $this->showProject($list);
        }

        $projects = $request->user()->todoLists()->projects()->whereNull('finished_at')->orderBy('position');

        return view('lists.show', [
            'list' => $list,
            'projectOptions' => (clone $projects)->get(['id', 'name']),
            'dashboard' => $list->isToday()
                ? $projects->where('is_active', true)->reorder('last_used_at', 'desc')->orderBy('position')->with(['openProjectTasks' => fn ($query) => $query->withExists('subtasks')->with('list')])->get()
                : collect(),
            'openTasks' => $list->openTasks()->withProgress()->with(['list', 'project'])->get(),
            'completedTasks' => $list->completedTasks()->withProgress()->reorder('completed_at', 'desc')->get(),
        ]);
    }

    private function showProject(TodoList $project): View
    {
        TodoList::markUsed($project->id);
        $project->load(['openProjectTasks' => fn ($query) => $query->withProgress()->with('list')]);
        $tasks = $project->pressingTasks();
        $nextStep = $project->nextStep();

        return view('lists.project', [
            'list' => $project,
            'openTasks' => $tasks,
            'nextStep' => $nextStep,
            'groups' => $tasks->reject(fn (Task $task) => $task->is($nextStep))
                ->groupBy(fn (Task $task) => $project->urgency($task)),
            'completedTasks' => $project->completedProjectTasks()->withProgress()->reorder('completed_at', 'desc')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(array_keys(TodoList::TYPES))],
        ]);

        $nextPosition = ($request->user()->todoLists()->max('position') ?? -1) + 1;

        $list = DB::transaction(function () use ($request, $validated, $nextPosition) {
            $list = $request->user()->todoLists()->create([...$validated, 'position' => $nextPosition]);
            if ($list->isEssay()) {
                foreach (TodoList::ESSAY_STEPS as $position => $title) {
                    $list->tasks()->create(compact('title', 'position'));
                }
            }

            return $list;
        });

        return redirect()->route('lists.show', $list);
    }

    public function update(Request $request, TodoList $list): RedirectResponse|JsonResponse
    {
        $this->authorizeList($request, $list);
        abort_if($list->system_key !== null, 403);

        $list->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'goal' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'type' => ['sometimes', Rule::in(array_keys(TodoList::TYPES))],
            ...$this->noteAndLinkRules(),
        ]));

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect()->route('lists.show', $list);
    }

    public function finish(Request $request, TodoList $list): RedirectResponse
    {
        $this->authorizeList($request, $list);
        abort_if($list->system_key !== null, 403);

        $list->update(['finished_at' => $list->finished_at ? null : now()]);

        return redirect()->route('lists.show', $list);
    }

    public function destroy(Request $request, TodoList $list): RedirectResponse
    {
        $this->authorizeList($request, $list);
        abort_if($list->system_key !== null, 403);

        DB::transaction(function () use ($list) {
            // Includes tasks currently planned in Today or This Week.
            Task::withTrashed()->where('project_id', $list->id)->forceDelete();
            $list->delete();
        });

        return redirect()->route('planning', 'today');
    }

    protected function authorizeList(Request $request, TodoList $list): void
    {
        abort_unless($list->user_id === $request->user()->id, 404);
    }
}
