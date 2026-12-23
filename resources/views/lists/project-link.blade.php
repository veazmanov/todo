<a class="flex-1 min-w-0 break-words hover:underline" href="{{ $task->taskUrl() }}">
    <span class="block text-xs text-stone-500">Project · {{ $task->done_count }}/{{ $task->subtasks_count }} done</span>
    @include('lists.block-status')
    <span class="font-semibold">{{ $task->title }} →</span>
</a>
