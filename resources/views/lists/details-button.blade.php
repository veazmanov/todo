<button type="button" class="td-btn td-btn-ghost shrink-0" aria-label="Details for {{ $task->title }}"
    data-blocked="{{ (int) $task->blocked }}" data-reason="{{ $task->blocked_reason }}" data-follow="{{ $task->follow_up_on }}"
    data-complete="{{ (int) $task->isComplete() }}"
    data-page="{{ $task->taskUrl() }}"
    data-project="{{ (int) $task->is_project }}" data-goal="{{ $task->goal }}"
    data-url="{{ route('tasks.update', $task) }}" data-title="{{ $task->title }}" data-notes="{{ json_encode($task->noteEntries()) }}"
    data-list="{{ $task->todo_list_id }}" data-link="{{ $task->url }}"
    data-remind="{{ $task->remind_on }}" data-email="{{ (int) $task->email_reminder }}"
    @click="editTask($el.dataset)">
    {{ $task->is_project ? 'Edit' : ($task->noteEntries() ? 'Notes' : 'Details') }}
</button>
