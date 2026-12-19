import Sortable from 'sortablejs';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('taskEditor', () => ({
    sidebarOpen: false,
    shortcutLabel: /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K',
    editing: false,
    taskPage: null,
    title: '',
    project: false,
    converting: false,
    goal: '',
    notes: [],
    newSubtasks: [],
    link: '',
    expanded: false,
    nextKey: 0,
    remindOn: '',
    emailReminder: false,
    error: '',
    saving: false,

    shortcut(event) {
        if (event.key === '/' && !this.$refs.editor.open && !event.target.matches('input, textarea, select, [contenteditable]')) {
            event.preventDefault();
            this.sidebarOpen = window.matchMedia('(max-width: 639px)').matches;
            this.$nextTick(() => this.$refs.search.focus());
        }
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (!this.$refs.editor.open) this.capture();
        }
    },

    capture() {
        const select = this.$refs.destination;
        select.selectedIndex = Array.from(select.options).findIndex(option => option.dataset.id === select.dataset.default);
        this.editTask({ title: '', url: null });
    },

    editTask({ title, notes = '[]', url, link = '', remind = '', email, list, page, project, goal = '' }) {
        this.taskPage = page;
        this.project = project === '1';
        this.converting = false;
        this.goal = goal;
        this.link = link;
        this.expanded = false;
        this.remindOn = remind;
        this.emailReminder = email === '1';
        if (url) {
            const select = this.$refs.destination;
            select.selectedIndex = Array.from(select.options).findIndex(option => option.dataset.id === list);
        }
        this.sidebarOpen = false;
        this.editing = url;
        this.title = title;
        this.newSubtasks = [];
        this.notes = JSON.parse(notes).map(note => ({...note, key: this.nextKey++}));
        this.error = '';
        this.$nextTick(() => {
            this.$refs.editor.showModal();
            this.$refs.title.focus();
        });
    },

    addSubtask() {
        this.newSubtasks.push({ title: '', key: this.nextKey++ });
        this.$nextTick(() => this.$refs.subtasks.querySelector('div:last-child input')?.focus());
    },

    addNote() {
        this.notes.push({ title: '', body: '', key: this.nextKey++ });
        this.$nextTick(() => this.$refs.notes.querySelector('article:last-child input')?.focus());
    },

    async save(form) {
        if (this.saving) return;
        this.saving = true;
        this.error = '';
        const data = Object.fromEntries(new FormData(form));
        data.new_subtasks = this.newSubtasks.map(item => item.title.trim()).filter(Boolean);
        data.note_entries = this.notes.map(({title, body}) => ({title, body}));
        if (this.editing) {
            if (this.converting) data.convert = true;
            data.todo_list_id = this.$refs.destination.selectedOptions[0].dataset.id;
        }

        try {
            const response = await fetch(this.editing || this.$refs.destination.value, {
                method: this.editing ? 'PATCH' : 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(data),
            });
            const result = await response.json();
            if (response.ok && result.saved) {
                if (result.redirect) window.location.assign(result.redirect);
                else window.location.reload();
                return;
            }
            this.error = response.status === 422 ? result.message : 'Unable to save. Check your session and try again.';
        } catch {
            this.error = 'Could not confirm the save. Check your connection.';
        }
        this.saving = false;
    },
}));

Alpine.start();

document.querySelectorAll('[data-order]').forEach(container => {
    const sortable = Sortable.create(container, {
        animation: 140,
        handle: '.drag-handle',
        draggable: '[data-id]',
        async onEnd({ oldIndex, newIndex }) {
            if (oldIndex === newIndex) return;
            sortable.option('disabled', true);
            try {
                const response = await fetch(container.dataset.order, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({ ids: sortable.toArray().map(Number) }),
                });
                if (response.status !== 204) throw new Error();
            } catch {
                alert('Could not save this order. Reloading the current list.');
                window.location.reload();
            } finally {
                sortable.option('disabled', false);
            }
        },
    });

    container.addEventListener('keydown', event => {
        if (!event.target.matches('.drag-handle') || sortable.option('disabled')) return;
        const direction = { ArrowUp: -1, ArrowDown: 1 }[event.key];
        if (!direction) return;
        event.preventDefault();
        const row = event.target.closest('[data-id]');
        const oldIndex = Array.from(container.children).indexOf(row);
        const newIndex = oldIndex + direction;
        const sibling = container.children[newIndex];
        if (!sibling) return;
        if (direction < 0) sibling.before(row);
        else sibling.after(row);
        event.target.focus();
        sortable.option('onEnd')({ oldIndex, newIndex });
    });
});

// Keep a list left open overnight current without discarding drafts.
const refreshAt = Number(document.body.dataset.refreshAt);
if (refreshAt && refreshAt > Date.now()) {
    const refresh = () => {
        if (Date.now() < refreshAt || document.hidden || document.querySelector('dialog[open]')) return;
        const dirty = Array.from(document.querySelectorAll('input:not(dialog input)'))
            .some(input => input.value !== input.defaultValue);
        if (!dirty) window.location.reload();
    };
    setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', refresh);
}
