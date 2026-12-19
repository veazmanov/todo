<button type="button" class="td-btn td-btn-ghost shrink-0" aria-label="Details for {{ $task->title }}"
    data-url="{{ route('tasks.update', $task) }}" data-title="{{ $task->title }}" data-notes="{{ $task->notes }}"
    @click="editTask($el.dataset)">
    {{ $task->notes ? 'Notes' : 'Details' }}
</button>
