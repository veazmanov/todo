<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function project(Request $request, Task $project): View
    {
        $this->authorizeTask($request, $project);
        abort_if($request->routeIs('projects.show') && ! $project->is_project, 404);

        return view('lists.show', [
            'list' => $project->list,
            'project' => $project,
            'openTasks' => $project->subtasks()->visible()->whereNull('completed_at')->withProgress()->get(),
            'completedTasks' => $project->subtasks()->visible()->whereNotNull('completed_at')->withProgress()->reorder('completed_at', 'desc')->get(),
        ]);
    }

    public function store(Request $request, TodoList $list, ?Task $project = null): RedirectResponse|JsonResponse
    {
        $this->authorizeList($request, $list);

        $validated = $this->fields($request);

        abort_if($project && $project->todo_list_id !== $list->id, 404);
        $siblings = $project ? $project->subtasks() : $list->tasks()->whereNull('parent_id');
        $nextPosition = ($siblings->max('position') ?? -1) + 1;

        $task = $list->tasks()->make([...$validated, 'position' => $nextPosition, 'parent_id' => $project?->id]);
        if (! $project && $list->system_key === 'today' && $request->boolean('maybe')) {
            $task->maybe_on = Task::today();
        }
        $this->saveInList($task, null, $request->input('new_subtasks', []));
        if ($project) {
            return redirect($project->taskUrl())->with('task_added', true);
        }

        if ($request->expectsJson()) {
            return response()->json(['saved' => true], 201);
        }

        return redirect($list->pageUrl())->with('task_added', $task->maybe_on ? 'maybe' : 'default');
    }

    public function update(Request $request, Task $task): RedirectResponse|JsonResponse
    {
        $this->authorizeTask($request, $task);

        $validated = $this->fields($request, updating: true);

        abort_if($task->isComplete() && $request->boolean('blocked'), 422);

        $convert = $request->boolean('convert');
        if ($convert && ! $task->is_project) {
            $task->is_project = true;
            $task->completed_at = null;
        }
        if ($task->is_project) {
            $validated += $request->validate(['goal' => ['nullable', 'string', 'max:2000']]);
        }

        $destination = null;
        if ($request->has('todo_list_id')) {
            $request->validate(['todo_list_id' => ['integer', 'min:1']]);
            $destination = $request->user()->todoLists()->findOrFail($request->integer('todo_list_id'));
        }

        $task->fill($validated);
        if ($task->isDirty('remind_on')) {
            $task->reminder_sent_at = null;
        }
        $this->saveInList($task, $destination, $request->input('new_subtasks', []));

        if ($convert) {
            return $request->expectsJson()
                ? response()->json(['saved' => true, 'redirect' => $task->taskUrl()])
                : redirect($task->taskUrl());
        }

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect($task->containerUrl());
    }

    public function defer(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        abort_if($task->isComplete(), 409);

        $task->remind_on = now(Task::TIMEZONE)->addWeeks(2)->toDateString();
        $task->reminder_sent_at = null;
        $task->maybe_on = null;
        $task->save();

        return redirect($task->list->pageUrl());
    }

    public function plan(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        $source = $task->list;
        abort_if(! $source->system_key || $task->parent_id || $task->isComplete(), 409);
        $request->validate([
            'destination' => ['required', 'string', Rule::in([...array_keys(TodoList::PLANNING), 'maybe'])],
        ]);
        $key = $request->input('destination');
        if ($source->system_key === 'today' && in_array($key, ['today', 'maybe'], true)) {
            $task->maybe_on = $key === 'maybe' ? Task::today() : null;
            $task->save();

            return redirect($source->pageUrl())->with('moved_to', $task->maybe_on ? 'Maybe' : 'For sure');
        }
        abort_if($key === 'maybe', 422);
        $destination = $request->user()->planningList($key);
        $task->moveTo($destination);

        return redirect($source->pageUrl())->with('moved_to', $destination->name);
    }

    private function saveInList(Task $task, ?TodoList $destination, array $newSubtasks = []): void
    {
        DB::transaction(function () use ($task, $destination, $newSubtasks) {
            if ($destination) {
                $task->moveTo($destination);
            } else {
                $task->save();
            }
            if ($newSubtasks) {
                $position = ($task->subtasks()->max('position') ?? -1) + 1;
                foreach ($newSubtasks as $title) {
                    $task->subtasks()->create([
                        'title' => $title,
                        'todo_list_id' => $task->todo_list_id,
                        'position' => $position++,
                    ]);
                }
            }
        });
    }

    public function toggle(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        if ($task->maybe_on && $task->maybe_on < Task::today()) {
            $task->maybe_on = null;
        }
        $task->update([
            'blocked' => false,
            'blocked_reason' => null,
            'follow_up_on' => null,
            'completed_at' => $task->isComplete() ? null : now(),
        ]);

        return redirect($task->containerUrl());
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        if ($task->is_project || $task->subtasks()->exists()) {
            $request->validate(['confirm_project' => ['accepted']]);
        }
        $task->delete();

        return redirect($task->containerUrl());
    }

    private function fields(Request $request, bool $updating = false): array
    {
        $request->validate([
            'new_subtasks' => ['array', 'list', 'max:100'],
            'new_subtasks.*' => ['required', 'string', 'max:255'],
        ]);
        $fields = $request->validate([
            'title' => [$updating && $request->has('note_entries') ? 'sometimes' : 'required', 'filled', 'string', 'max:255'],
            'blocked' => ['boolean'],
            'blocked_reason' => ['nullable', 'string', 'max:255', 'exclude_unless:blocked,true,1'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'exclude_unless:blocked,true,1'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'note_entries' => ['array', 'list', 'max:100'],
            'note_entries.*' => ['array:title,body'],
            'note_entries.*.title' => ['required', 'string', 'max:255'],
            'note_entries.*.body' => ['nullable', 'string', 'max:20000'],
            'remind_on' => ['nullable', 'date_format:Y-m-d'],
            'email_reminder' => ['boolean'],
        ]);
        if ($request->has('blocked') && ! $request->boolean('blocked')) {
            $fields['blocked_reason'] = null;
            $fields['follow_up_on'] = null;
        }
        if (isset($fields['note_entries'])) {
            $fields['notes'] = null;
        }
        if ($request->has('remind_on') || $request->has('email_reminder')) {
            $fields['email_reminder'] = $request->filled('remind_on') && $request->boolean('email_reminder');
        }

        return $fields;
    }

    protected function authorizeList(Request $request, TodoList $list): void
    {
        abort_unless($list->user_id === $request->user()->id, 404);
    }

    protected function authorizeTask(Request $request, Task $task): void
    {
        abort_unless($task->list->user_id === $request->user()->id, 404);
    }
}
