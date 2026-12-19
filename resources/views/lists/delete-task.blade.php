<form method="POST" action="{{ route('tasks.destroy', $task) }}"
    @if ($task->is_project) onsubmit="return confirm('Delete this project and all nested subtasks?')" @endif>
    @csrf
    @method('DELETE')
    @if ($task->is_project)
        <input type="hidden" name="confirm_project" value="1">
    @endif
    <button type="submit" class="text-xs text-stone-500 hover:text-red-700">Delete</button>
</form>
