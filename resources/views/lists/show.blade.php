<x-app-layout :active-list="$list">
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        @if (isset($project))
            @include('lists.project-header')
        @elseif ($list->system_key)
            @if ($list->system_key === 'today')
                <p class="mb-1 text-sm text-stone-500">{{ now(\App\Models\Task::TIMEZONE)->format('l, j F') }}</p>
            @endif
            <h1 class="text-2xl font-semibold mb-6">{{ $list->name }}</h1>
            @if (session('moved_to'))
                <p role="status" class="mb-3 text-sm text-stone-600">Moved to {{ session('moved_to') }}.</p>
            @endif
        @else
            <div class="flex items-center justify-between gap-4 mb-6" x-data="{ renaming: false }">
                <form method="POST" action="{{ route('lists.update', $list) }}" class="flex-1 min-w-0" x-show="renaming" x-cloak>
                    @csrf
                    @method('PATCH')
                    <input type="text" name="name" value="{{ $list->name }}" maxlength="255" required
                        class="text-2xl font-semibold w-full bg-transparent border-b"
                        style="color: var(--ink); border-color: var(--line);"
                        @blur="$el.form.requestSubmit()" x-init="$nextTick(() => $el.focus())">
                </form>

                <h1 class="text-2xl font-semibold truncate" style="color: var(--ink);" x-show="!renaming" @click="renaming = true">
                    {{ $list->name }}
                </h1>

                <form method="POST" action="{{ route('lists.destroy', $list) }}"
                    onsubmit="return confirm('{{ __('Delete this list and everything in it?') }}')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs" style="color: var(--ink-soft);"
                        onmouseover="this.style.color='var(--error-red)'" onmouseout="this.style.color='var(--ink-soft)'">
                        {{ __('Delete list') }}
                    </button>
                </form>
            </div>
        @endif

        <form method="POST" action="{{ isset($project) ? route('projects.store', [$list, $project]) : route('tasks.store', $list) }}" class="mb-6 flex items-center gap-2">
            @csrf
            <input type="text" name="title" required maxlength="255" value="{{ old('title') }}"
                @if (session('task_added') && ($list->system_key || isset($project))) autofocus @endif
                placeholder="{{ isset($project) ? 'Add a subtask…' : ($list->system_key === 'today' ? 'What do you need to do today?' : 'Add a task…') }}"
                class="td-input-plain text-base min-w-0" style="border-bottom: 1px solid var(--line);">
            @if ($list->system_key || isset($project))
                <button class="td-btn td-btn-solid" type="submit">Add</button>
            @endif
        </form>
        @error('title')
            <p class="td-error -mt-4 mb-4">{{ $message }}</p>
        @enderror

        <div data-order="{{ isset($project) ? route('projects.order', [$list, $project]) : route('tasks.order', $list) }}">
            @forelse ($openTasks as $task)
                <div class="td-task-row flex-wrap" data-id="{{ $task->id }}" id="task-{{ $task->id }}">
                    <button class="drag-handle" type="button" aria-label="Reorder {{ $task->title }}">⠿</button>
                    <form method="POST" action="{{ route('tasks.toggle', $task) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="td-checkbox" aria-label="{{ __('Mark done') }}"></button>
                    </form>

                    @if ($task->is_project)
                        @include('lists.project-link')
                    @else
                    <form method="POST" action="{{ route('tasks.update', $task) }}" class="flex-1 min-w-0">
                        @csrf
                        @method('PATCH')
                        <input type="text" name="title" value="{{ $task->title }}" maxlength="255"
                            class="td-input-plain td-task-title" style="padding: 0;"
                            onchange="this.form.requestSubmit()">
                        @include('lists.url')
                        @include('lists.subtask-link')
                    </form>

                    @endif
                    @include('lists.details-button')
                    @include('lists.delete-task')
                    @if ($list->system_key && !isset($project))
                        <form method="POST" action="{{ route('tasks.plan', $task) }}"
                            aria-label="Move {{ $task->title }}" class="flex w-full items-center gap-1 pl-6 sm:pl-14">
                            @csrf
                            @method('PATCH')
                            <span class="text-xs text-stone-500 mr-1">Move to</span>
                            @foreach (\App\Models\TodoList::PLANNING as $key => $label)
                                @continue($key === $list->system_key)
                                <button name="destination" value="{{ $key }}"
                                    class="rounded-md bg-stone-100 px-2 py-2 text-xs hover:bg-stone-200">{{ $label }}</button>
                            @endforeach
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-sm py-6" style="color: var(--ink-soft);">
                    {{ __('Nothing here yet — add your first task above.') }}
                </p>
            @endforelse
        </div>

        @if ($completedTasks->isNotEmpty())
            <div class="mt-8" x-data="{ open: false }">
                <button type="button" @click="open = !open" class="text-xs font-semibold uppercase tracking-wide"
                    style="color: var(--ink-soft);">
                    {{ __('Completed') }} ({{ $completedTasks->count() }})
                </button>

                <div x-show="open" x-cloak class="mt-2">
                    @foreach ($completedTasks as $task)
                        <div class="td-task-row">
                            <form method="POST" action="{{ route('tasks.toggle', $task) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="td-checkbox" checked aria-label="{{ __('Mark not done') }}"></button>
                            </form>

                            @if ($task->is_project)
                                @include('lists.project-link')
                            @else
                                <div class="flex-1 min-w-0">
                                    <p class="td-task-title is-done">{{ $task->title }}</p>
                                    @include('lists.subtask-link')
                                </div>

                            @endif
                            @include('lists.details-button')
                            @include('lists.delete-task')
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
