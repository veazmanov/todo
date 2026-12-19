@if ($task->url)
    <a class="block text-xs text-stone-600 hover:underline truncate" href="{{ $task->url }}"
        target="_blank" rel="noopener noreferrer" title="{{ $task->url }}">{{ $task->url }} ↗</a>
@endif
