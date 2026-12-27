<x-app-layout :active-list="$list">
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        <div class="flex items-start gap-3 justify-between mb-5">
            <div class="min-w-0">
                <p class="text-sm text-stone-500">
                    {{ $list->finished_at ? 'Finished ' : ($list->is_active ? '' : 'Paused ') }}{{ \App\Models\TodoList::TYPES[$list->type] }}
                </p>
                <h1 class="text-2xl font-semibold break-words">{{ $list->name }}</h1>
                @if ($list->goal)
                    <p class="mt-1 text-sm whitespace-pre-wrap break-words text-stone-600">{{ $list->goal }}</p>
                @endif
                @include('lists.url', ['task' => $list])
            </div>
            @include('lists.edit-project', ['label' => 'Edit'])
        </div>
        @if (session('moved_to'))
            <p role="status" class="mb-3 text-sm text-stone-600">Moved to {{ session('moved_to') }}.</p>
        @endif

        <section class="mb-6 rounded-lg border border-stone-200 bg-stone-50 p-4" aria-labelledby="next-step-heading">
            <h2 id="next-step-heading" class="text-sm font-semibold">Next step</h2>
            @if ($nextStep)
                @include('lists.task-row', ['task' => $nextStep, 'returnTo' => 'project', 'draggable' => false])
                @unless ($nextStep->is_next_step)
                    <p class="mt-2 text-xs text-stone-500">Picked from the top of your tasks. Use ••• on any task to pin a different one.</p>
                @endunless
            @else
                <p class="mt-1 text-sm text-stone-600">
                    {{ $openTasks->isEmpty() ? 'Add a task below and it becomes the next step.' : 'Every open task is blocked.' }}
                </p>
            @endif
        </section>

        <div x-data="similarTasks('{{ route('tasks.similar') }}')">
        <form method="POST" action="{{ route('tasks.store', $list) }}" class="mb-6 flex items-center gap-2">
            @csrf
            <input type="text" name="title" required @input="check($event.target.value)" maxlength="255" value="{{ old('title') }}" @if (session('task_added')) autofocus @endif
                placeholder="Add a task…" aria-label="Add a task" class="td-input-plain text-base min-w-0" style="border-bottom: 1px solid var(--line);">
            <button class="td-btn td-btn-solid" type="submit">Add</button>
        </form>
        @include('lists.similar', ['class' => '-mt-4 mb-4'])
        </div>
        @error('title')
            <p class="td-error -mt-4 mb-4">{{ $message }}</p>
        @enderror

        @foreach (\App\Models\TodoList::URGENCY as $group)
            @continue(! $groups->has($group))
            @php($sortable = $group !== 'Blocked')
            <section class="mb-6">
                <h2 class="text-sm font-semibold mb-1">{{ $group }}</h2>
                <div @if ($sortable) data-order="{{ route('tasks.order', [$groups[$group]->first()->list, 'in_project' => $list->id]) }}" @endif>
                    @foreach ($groups[$group] as $task)
                        @include('lists.task-row', ['returnTo' => 'project', 'draggable' => $sortable])
                    @endforeach
                </div>
            </section>
        @endforeach

        @if ($list->isEssay())
            <div class="flex items-center justify-between gap-3 mt-8 mb-3">
                <h2 class="text-sm font-semibold">Notes</h2>
                @include('lists.edit-project', ['label' => 'Add note', 'addsNote' => true])
            </div>
            @if (! $list->note_entries)
                <p class="mb-4 text-sm text-stone-600">Keep quotes, sources and ideas here.</p>
            @endif
        @endif
        @foreach ($list->note_entries ?? [] as $note)
            <details class="mb-4 border-b border-stone-200 pb-3 text-sm">
                <summary class="cursor-pointer font-semibold break-words">{{ $note['title'] }}</summary>
                <p class="mt-2 whitespace-pre-wrap break-words text-stone-600">{{ $note['body'] ?? '' }}</p>
            </details>
        @endforeach

        @include('lists.completed-tasks', ['returnTo' => 'project'])

        <div class="mt-10 pt-4 border-t border-stone-200 flex items-center justify-between gap-3">
            <form method="POST" action="{{ route('lists.finish', $list) }}">
                @csrf
                @method('PATCH')
                <button class="td-btn td-btn-ghost">{{ $list->finished_at ? 'Reopen project' : 'Finish project' }}</button>
            </form>
            <form method="POST" action="{{ route('lists.destroy', $list) }}"
                onsubmit="return confirm('Delete this project and all its tasks, including planned ones?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-xs text-stone-500 hover:text-red-700">Delete project</button>
            </form>
        </div>
    </div>
</x-app-layout>
