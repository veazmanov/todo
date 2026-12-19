<a class="block text-xs text-stone-500 py-1 hover:underline" href="{{ $task->taskUrl() }}">
    @if ($task->subtasks_count)
        Subtasks · {{ $task->done_count }}/{{ $task->subtasks_count }} done →
    @else
        + Add subtask
    @endif
</a>
