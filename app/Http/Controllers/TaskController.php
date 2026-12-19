<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TodoList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function store(Request $request, TodoList $list): RedirectResponse|JsonResponse
    {
        $this->authorizeList($request, $list);

        $validated = $this->fields($request);

        $nextPosition = ($list->tasks()->max('position') ?? -1) + 1;

        $list->tasks()->create([...$validated, 'position' => $nextPosition]);

        if ($request->expectsJson()) {
            return response()->json(['saved' => true], 201);
        }

        return redirect()->route('lists.show', $list);
    }

    public function update(Request $request, Task $task): RedirectResponse|JsonResponse
    {
        $this->authorizeTask($request, $task);

        $validated = $this->fields($request);

        if ($request->has('todo_list_id')) {
            $request->validate(['todo_list_id' => ['integer', 'min:1']]);
            $destination = $request->user()->todoLists()->findOrFail($request->integer('todo_list_id'));
            if ($destination->id !== $task->todo_list_id) {
                $task->list()->associate($destination);
                $task->position = ($destination->tasks()->max('position') ?? -1) + 1;
            }
        }

        $task->fill($validated);
        if ($task->isDirty('remind_on')) {
            $task->reminder_sent_at = null;
        }
        $task->save();

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect()->route('lists.show', $task->list);
    }

    public function toggle(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        $task->update([
            'completed_at' => $task->isComplete() ? null : now(),
        ]);

        return redirect()->route('lists.show', $task->list);
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeTask($request, $task);

        $list = $task->list;
        $task->delete();

        return redirect()->route('lists.show', $list);
    }

    private function fields(Request $request): array
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'string', 'max:500'],
            'remind_on' => ['nullable', 'date_format:Y-m-d'],
            'email_reminder' => ['boolean'],
        ]);
        if (array_key_exists('tags', $fields)) {
            $fields['tags'] = collect(explode(',', $fields['tags'] ?? ''))
                ->map(fn ($tag) => mb_strtolower(trim(ltrim(trim($tag), '#'))))
                ->reject(fn ($tag) => $tag === '')->uniqueStrict()->values()->all();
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
