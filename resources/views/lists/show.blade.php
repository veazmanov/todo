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

        @if (!isset($project) && $list->system_key === 'today')
            <section>
                <h2 class="text-lg font-semibold mb-2">For sure</h2>
                @include('lists.open-tasks', ['openTasks' => $openTasks->whereNull('maybe_on'), 'maybe' => false])
            </section>
            <section class="mt-8">
                <h2 class="text-lg font-semibold">Maybe</h2>
                <p class="text-sm text-stone-500 mb-3">Unfinished tasks return to Inbox at midnight.</p>
                @include('lists.open-tasks', ['openTasks' => $openTasks->whereNotNull('maybe_on'), 'maybe' => true])
            </section>
        @else
            @include('lists.open-tasks', ['maybe' => false])
        @endif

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
