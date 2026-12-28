<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function project(Request $request, Task $project): View
    {
        $this->authorizeTask($request, $project);
        TodoList::markUsed($project->project_id);

        return view('lists.show', [
            'list' => $project->list,
            'project' => $project,
            'openTasks' => $project->subtasks()->visible()->whereNull('completed_at')->withProgress()->get(),
            'completedTasks' => $project->subtasks()->visible()->whereNotNull('completed_at')->withProgress()->reorder('completed_at', 'desc')->get(),
        ]);
    }

    /** Open tasks sharing at least half the words of a title being typed. */
    public function similar(Request $request): JsonResponse
    {
        $title = $request->validate(['title' => ['required', 'string', 'max:255']])['title'];
        $words = str($title)->lower()->matchAll('/[\p{L}\p{N}]{3,}/u')
            ->diff(['the', 'and', 'for', 'with', 'from'])->unique()->take(12)->values();
        if ($words->isEmpty()) {
            return response()->json([]);
        }

        $score = fn (Task $task) => $words->filter(fn (string $word) => str_contains(mb_strtolower($task->title), $word))->count();
        $matches = $request->user()->tasks()->with(['list', 'project'])->whereNull('completed_at')
            ->where(fn ($query) => $words->each(fn (string $word) => $query->orWhere('tasks.title', 'like', "%{$word}%")))
            ->latest('tasks.updated_at')->limit(100)->get()
            ->filter(fn (Task $task) => $score($task) * 2 >= $words->count())
            ->sortByDesc($score)->take(3)->values();

        return response()->json($matches->map(fn (Task $task) => [
            'title' => $task->title,
            'url' => $task->taskUrl(),
            'place' => collect([$task->project?->name, $task->list->name])->filter()->unique()->join(' · '),
        ]));
    }

    public function store(Request $request, TodoList $list, ?Task $project = null): RedirectResponse|JsonResponse
    {
        $this->authorizeList($request, $list);

        $validated = $this->fields($request);

        abort_if($project && $project->todo_list_id !== $list->id, 404);
        $taskProject = $project ? $project->project : $this->requestedProject($request);
        // Unplanned project tasks live in the project, not in the Inbox.
        $destination = ! $project && $taskProject && $list->isInbox() ? $taskProject : $list;
        $nextPosition = $project
            ? ($project->subtasks()->max('position') ?? -1) + 1
            : $destination->positionForNewTask();

        $task = $destination->tasks()->make([
            ...$validated, 'position' => $nextPosition, 'parent_id' => $project?->id, 'project_id' => $taskProject?->id,
        ]);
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

        return redirect($list->pageUrl())->with([
            'task_added' => $task->maybe_on ? 'maybe' : 'default',
            'task_project' => $task->project_id,
        ]);
    }

    public function update(Request $request, Task $task): RedirectResponse|JsonResponse
    {
        $this->authorizeTask($request, $task);

        $validated = $this->fields($request, updating: true);

        abort_if($task->isComplete() && $request->boolean('blocked'), 422);

        $convert = $request->boolean('convert');
        $goal = $request->validate(['goal' => ['nullable', 'string', 'max:2000']])['goal'] ?? null;

        $destination = null;
        if ($request->has('todo_list_id')) {
            $request->validate(['todo_list_id' => ['integer', 'min:1']]);
            $destination = $request->user()->todoLists()->findOrFail($request->integer('todo_list_id'));
        }
        $project = $request->has('project_id') ? $this->requestedProject($request) : $task->project;

        $task->fill($validated);
        if ($task->isDirty('remind_on')) {
            $task->reminder_sent_at = null;
        }
        $converted = DB::transaction(function () use ($request, $task, $destination, $project, $convert, $goal) {
            $this->saveInList($task, $destination, $request->input('new_subtasks', []), $project);

            return $convert ? $task->convertToProject($goal) : null;
        });

        if ($converted) {
            return $request->expectsJson()
                ? response()->json(['saved' => true, 'redirect' => $converted->pageUrl()])
                : redirect($converted->pageUrl());
        }

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect($this->returnUrl($request, $task));
    }

    /** Pin the task as its project's next step, or unpin it. */
    public function nextStep(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        abort_if(! $task->project_id || $task->parent_id || $task->isComplete(), 409);

        DB::transaction(function () use ($task) {
            $pin = ! $task->is_next_step;
            Task::where('project_id', $task->project_id)->where('is_next_step', true)->update(['is_next_step' => false]);
            Task::whereKey($task->id)->update(['is_next_step' => $pin]);
        });

        return redirect($task->project->pageUrl());
    }

    /** File an existing task under a project, keeping its plan. */
    public function assignProject(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        abort_if($task->parent_id, 409);
        $project = $this->requestedProject($request);
        $source = $task->list;
        $task->moveTo($source->system_key ? $source : $request->user()->inbox(), $project);

        return redirect($source->pageUrl())->with('moved_to', $project->name ?? 'No project');
    }

    public function defer(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        abort_if($task->isComplete(), 409);

        $task->remind_on = now(Task::TIMEZONE)->addWeeks(2)->toDateString();
        $task->reminder_sent_at = null;
        $task->maybe_on = null;
        $task->save();

        return redirect($this->returnUrl($request, $task, $task->list->pageUrl()));
    }

    public function plan(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);
        $source = $task->list;
        abort_if($task->parent_id || $task->isComplete(), 409);
        $request->validate([
            'destination' => ['required', 'string', Rule::in([...array_keys(TodoList::PLANNING), 'maybe'])],
        ]);
        $key = $request->input('destination');
        if ($source->system_key === 'today' && in_array($key, ['today', 'maybe'], true)) {
            $task->maybe_on = $key === 'maybe' ? Task::today() : null;
            $task->save();

            return redirect($this->returnUrl($request, $task, $source->pageUrl()))->with('moved_to', $task->maybe_on ? 'Maybe' : 'For sure');
        }
        abort_if($key === 'maybe', 422);
        $destination = $request->user()->planningList($key);
        $task->moveTo($destination, $task->project);

        return redirect($this->returnUrl($request, $task, $source->pageUrl()))->with('moved_to', $task->list->name);
    }

    private function saveInList(Task $task, ?TodoList $destination, array $newSubtasks = [], ?TodoList $project = null): void
    {
        DB::transaction(function () use ($task, $destination, $newSubtasks, $project) {
            if ($destination) {
                $task->moveTo($destination, $project);
            } else {
                $task->save();
            }
            if ($newSubtasks) {
                $position = ($task->subtasks()->max('position') ?? -1) + 1;
                foreach ($newSubtasks as $title) {
                    $task->subtasks()->create([
                        'title' => $title,
                        'todo_list_id' => $task->todo_list_id,
                        'project_id' => $task->project_id,
                        'position' => $position++,
                    ]);
                }
            }
        });
    }

    public function toggle(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        $before = $task->only(['maybe_on', 'is_next_step', 'blocked', 'blocked_reason', 'follow_up_on', 'completed_at']);
        if ($task->maybe_on && $task->maybe_on < Task::today()) {
            $task->maybe_on = null;
        }
        $task->is_next_step = false;
        $task->update([
            'blocked' => false,
            'blocked_reason' => null,
            'follow_up_on' => null,
            'completed_at' => $task->isComplete() ? null : now(),
        ]);
        if ($task->isComplete()) {
            $this->offerUndo($request, $task, 'Completed', $before);
        }

        return redirect($this->returnUrl($request, $task));
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        if ($task->subtasks()->exists()) {
            $request->validate(['confirm_project' => ['accepted']]);
        }
        $task->dismiss();
        $this->offerUndo($request, $task, 'Dismissed');

        return redirect($this->returnUrl($request, $task));
    }

    /** Reverse the last complete or dismiss of this session. */
    public function undo(Request $request): RedirectResponse
    {
        $undo = $request->session()->get('undo');
        abort_unless($undo && hash_equals($undo['id'], (string) $request->input('undo')), 409, 'This can no longer be undone.');
        $request->session()->forget('undo');

        $task = Task::withTrashed()->findOrFail($undo['task_id']);
        $this->authorizeTask($request, $task);
        if ($task->trashed()) {
            // A subtask cannot come back into a parent that is gone.
            abort_if($task->parent_id && ! $task->parent, 409, 'This can no longer be undone.');
            $task->undismiss();
        } elseif ($undo['before']) {
            $before = $undo['before'];
            if ($before['is_next_step'] && Task::where('project_id', $task->project_id)->where('is_next_step', true)->exists()) {
                $before['is_next_step'] = false;
            }
            $task->forceFill($before)->save();
        }

        return redirect($undo['return_to']);
    }

    /** @param array<string, mixed>|null $before */
    private function offerUndo(Request $request, Task $task, string $action, ?array $before = null): void
    {
        $request->session()->put('undo', [
            'id' => (string) Str::uuid(),
            'task_id' => $task->id,
            'before' => $before,
            'return_to' => $this->returnUrl($request, $task),
        ]);
        $request->session()->flash('undo_message', "{$action} “{$task->title}”");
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
            ...$this->noteAndLinkRules(),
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

    private function requestedProject(Request $request): ?TodoList
    {
        $request->validate(['project_id' => ['nullable', 'integer', 'min:1']]);

        return $request->filled('project_id')
            ? $request->user()->todoLists()->projects()->findOrFail($request->integer('project_id'))
            : null;
    }

    /** Stay on the page an action came from when it is not the task's own list. */
    private function returnUrl(Request $request, Task $task, ?string $default = null): string
    {
        return match ($request->input('return_to')) {
            'today' => route('planning', 'today'),
            'project' => $task->parent_id ? null : $task->project?->pageUrl(),
            default => null,
        } ?? $default ?? $task->containerUrl();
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
