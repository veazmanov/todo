@if ($task->project && $task->project_id !== $task->todo_list_id)
    <a class="hover:underline" href="{{ $task->project->pageUrl() }}">{{ $task->project->name }}</a> ·
@endif
<a class="hover:underline" href="{{ $task->list->pageUrl() }}">{{ $task->list->name }}</a>
@if ($task->parent)
    / <a class="hover:underline" href="{{ $task->containerUrl() }}">{{ $task->parent->title }}</a>
@endif
