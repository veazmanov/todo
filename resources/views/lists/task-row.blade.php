<div class="td-task-row" data-id="{{ $task->id }}" id="task-{{ $task->id }}">
    @if ($draggable ?? true)
        <button class="drag-handle" type="button" aria-label="Reorder {{ $task->title }}">⠿</button>
    @endif
    <form method="POST" action="{{ route('tasks.toggle', $task) }}">
        @csrf
        @method('PATCH')
        @include('lists.return-to')
        <button type="submit" class="td-checkbox" aria-label="{{ __('Mark done') }}" title="Mark done"></button>
    </form>
    @include('lists.delete-task')

    <div class="flex-1 min-w-0">
        <form method="POST" action="{{ route('tasks.update', $task) }}">
            @csrf
            @method('PATCH')
            @include('lists.return-to')
            <input type="text" name="title" value="{{ $task->title }}" maxlength="255" aria-label="Task title"
                class="td-input-plain td-task-title" style="padding: 0;"
                onchange="this.form.requestSubmit()">
        </form>
        @if (($returnTo ?? null) !== 'project' && ! $task->parent_id && $task->project)
            <a class="inline-block max-w-full truncate rounded bg-stone-100 px-1.5 py-0.5 text-xs text-stone-600 hover:underline"
                href="{{ $task->project->pageUrl() }}">{{ $task->project->name }}</a>
        @endif
        @include('lists.block-status')
        @include('lists.url')
        @include('lists.subtask-link')
    </div>

    @include('lists.details-button')
    @unless ($task->parent_id)
        @include('lists.task-actions')
    @endunless
</div>
