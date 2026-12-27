<form method="POST" action="{{ route('tasks.destroy', $task) }}" class="shrink-0">
    @csrf
    @method('DELETE')
    @include('lists.return-to')
    @if ($task->subtasks_exists)
        <input type="hidden" name="confirm_project" value="1">
    @endif
    <button type="submit" class="td-dismiss" aria-label="Dismiss {{ $task->title }}"
        title="Dismiss{{ $task->subtasks_exists ? ' with subtasks' : '' }} (deletes it)">×</button>
</form>
