<button type="button" class="td-btn td-btn-ghost shrink-0" aria-label="{{ $label }} {{ $list->name }}"
    data-project="1" data-active="{{ (int) $list->is_active }}" data-goal="{{ $list->goal }}" data-type="{{ $list->type }}"
    data-url="{{ route('lists.update', $list) }}" data-title="{{ $list->name }}"
    data-notes="{{ json_encode($list->note_entries ?? []) }}" data-link="{{ $list->url }}"
    @click="editTask($el.dataset){{ ($addsNote ?? false) ? '; addNote()' : '' }}">{{ $label }}</button>
