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
                        @include('lists.return-to')
                        <button type="submit" class="td-checkbox" checked aria-label="{{ __('Mark not done') }}"></button>
                    </form>
                    <div class="flex-1 min-w-0">
                        <p class="td-task-title is-done">{{ $task->title }}</p>
                        @include('lists.subtask-link')
                    </div>
                    @include('lists.details-button')
                    @include('lists.delete-task')
                </div>
            @endforeach
        </div>
    </div>
@endif
