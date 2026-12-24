<form method="POST" action="{{ isset($project) ? route('projects.store', [$list, $project]) : route('tasks.store', $list) }}" class="mb-6 flex items-center gap-2">
    @csrf
    @if ($maybe)
        <input type="hidden" name="maybe" value="1">
    @endif
    <input type="text" name="title" required maxlength="255" value="{{ (bool) old('maybe') === $maybe ? old('title') : '' }}"
        @if (session('task_added') && (session('task_added') === 'maybe') === $maybe && ($list->system_key || isset($project))) autofocus @endif
        placeholder="{{ isset($project) ? 'Add a subtask…' : ($maybe ? 'What might you do today?' : ($list->system_key === 'today' ? 'What do you need to do today?' : 'Add a task…')) }}"
        class="td-input-plain text-base min-w-0" style="border-bottom: 1px solid var(--line);">
    @if ($list->system_key || isset($project))
        <button class="td-btn td-btn-solid" type="submit">Add</button>
    @endif
</form>
@if ((bool) old('maybe') === $maybe)
@error('title')
    <p class="td-error -mt-4 mb-4">{{ $message }}</p>
@enderror
@endif

<div @if (!isset($project) && $list->system_key === 'today') data-today-section="{{ $maybe ? 'maybe' : 'today' }}" @endif
    data-order="{{ isset($project) ? route('projects.order', [$list, $project]) : route('tasks.order', $maybe ? [$list, 'maybe' => 1] : $list) }}">
    @foreach ($openTasks as $task)
        <div class="td-task-row" data-id="{{ $task->id }}" id="task-{{ $task->id }}">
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
                @include('lists.block-status')
                @include('lists.url')
                @include('lists.subtask-link')
            </form>

            @endif
            @include('lists.details-button')
            @if ($list->system_key && !isset($project))
                @include('lists.task-actions')
            @else
                @include('lists.delete-task')
            @endif
        </div>
    @endforeach
    @if ($openTasks->isEmpty() && (isset($project) || $list->system_key !== 'today'))
        <p class="text-sm py-6" style="color: var(--ink-soft);">
            {{ __('Nothing here yet — add your first task above.') }}
        </p>
    @endif
</div>
