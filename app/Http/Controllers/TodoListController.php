<?php

namespace App\Http\Controllers;

use App\Models\TodoList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TodoListController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $first = $request->user()->todoLists()->whereNull('system_key')->orderBy('position')->first();

        return redirect()->route('lists.show', $first ?? $request->user()->inbox());
    }

    /**
     * Every list at a glance, most recently active first. "Active" means the
     * newest task added; lists without tasks fall back to their own creation
     * date so a freshly created list still surfaces near the top.
     */
    public function overview(Request $request): View
    {
        $lists = $request->user()->todoLists()
            ->whereNull('system_key')
            ->withCount(['openTasks', 'completedTasks'])
            ->withMax(['tasks as last_task_added_at' => fn ($q) => $q->whereNull('parent_id')->visible()], 'created_at')
            ->withCasts(['last_task_added_at' => 'datetime'])
            ->with(['openTasks' => fn ($query) => $query->limit(3)])
            ->get()
            ->sortByDesc(fn (TodoList $list) => ($list->last_task_added_at ?? $list->created_at)->getTimestamp())
            ->values();

        return view('lists.overview', [
            'projects' => $lists,
        ]);
    }

    public function planning(Request $request, string $period): View
    {
        return $this->show($request, $request->user()->planningList($period));
    }

    public function show(Request $request, TodoList $list): View
    {
        $this->authorizeList($request, $list);

        return view('lists.show', [
            'list' => $list,
            'openTasks' => $list->openTasks()->withProgress()->get(),
            'completedTasks' => $list->completedTasks()->withProgress()->reorder('completed_at', 'desc')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $nextPosition = ($request->user()->todoLists()->max('position') ?? -1) + 1;

        $list = $request->user()->todoLists()->create([
            'name' => $validated['name'],
            'position' => $nextPosition,
        ]);

        return redirect()->route('lists.show', $list);
    }

    public function update(Request $request, TodoList $list): RedirectResponse
    {
        $this->authorizeList($request, $list);
        abort_if($list->system_key !== null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $list->update($validated);

        return redirect()->route('lists.show', $list);
    }

    public function destroy(Request $request, TodoList $list): RedirectResponse
    {
        $this->authorizeList($request, $list);
        abort_if($list->system_key !== null, 403);

        $list->delete();

        return redirect()->route('lists.index');
    }

    protected function authorizeList(Request $request, TodoList $list): void
    {
        abort_unless($list->user_id === $request->user()->id, 404);
    }
}
