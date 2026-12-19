<button type="button" class="td-btn td-btn-ghost shrink-0" aria-label="Details for {{ $task->title }}"
    data-url="{{ route('tasks.update', $task) }}" data-title="{{ $task->title }}" data-notes="{{ $task->notes }}"
    data-list="{{ $task->todo_list_id }}" data-tags="{{ implode(',', $task->tags ?? []) }}"
    data-remind="{{ $task->remind_on }}" data-email="{{ (int) $task->email_reminder }}"
    @click="editTask($el.dataset)">
    {{ $task->notes ? 'Notes' : 'Details' }}
</button>
