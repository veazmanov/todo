<form method="POST" action="{{ route('tasks.destroy', $task) }}"
    @if ($task->is_project || $task->subtasks_exists) onsubmit="return confirm('Delete this item and all nested subtasks?')" @endif>
    @csrf
    @method('DELETE')
    @if ($task->is_project || $task->subtasks_exists)
        <input type="hidden" name="confirm_project" value="1">
    @endif
    <button type="submit" class="text-xs text-stone-500 hover:text-red-700">Delete</button>
</form>
