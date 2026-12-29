import Sortable from 'sortablejs';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('taskEditor', () => ({
    sidebarOpen: false,
    shortcutLabel: /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K',
    editing: false,
    taskPage: null,
    title: '',
    blocked: false,
    complete: false,
    reason: '',
    follow: '',
    project: false,
    active: true,
    type: 'standard',
    home: '',
    savedHome: '',
    savedPlan: '',
    converting: false,
    goal: '',
    notes: [],
    noteTimer: null,
    noteSaving: false,
    noteStatus: '',
    savedNotes: '',
    notesChanged: false,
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
        this.editTask({ title: '', url: null, home: select.dataset.project });
    },

    editTask({ blocked, complete, reason = '', follow = '', title, notes = '[]', url, link = '', remind = '', email, list, page, project, active, type = 'standard', home = '', goal = '' }) {
        this.blocked = blocked === '1';
        this.complete = complete === '1';
        this.reason = reason;
        this.follow = follow;
        this.taskPage = page;
        this.project = project === '1';
        this.active = active !== '0';
        this.type = type;
        this.home = home;
        this.savedHome = home;
        this.converting = false;
        this.goal = goal;
        this.link = link;
        this.expanded = false;
        this.remindOn = remind;
        this.emailReminder = email === '1';
        const select = this.$refs.destination;
        if (url) {
            // Unplanned project tasks are stored in the project, shown here as the first option.
            select.selectedIndex = Math.max(0, Array.from(select.options).findIndex(option => option.dataset.id === list));
        }
        this.savedPlan = select.value;
        this.sidebarOpen = false;
        this.editing = url;
        this.title = title;
        this.newSubtasks = [];
        this.notesChanged = false;
        this.noteStatus = '';
        this.notes = JSON.parse(notes).map(note => ({...note, key: this.nextKey++}));
        this.savedNotes = this.notePayload();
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

    notePayload() {
        return JSON.stringify(this.notes.map(({title, body}) => ({title, body})));
    },

    queueNotes() {
        if (!this.editing) return;
        clearTimeout(this.noteTimer);
        this.noteStatus = 'Unsaved notes';
        this.noteTimer = setTimeout(() => this.saveNotes(), 600);
    },

    async saveNotes() {
        if (this.saving || this.noteSaving || !this.editing) return;
        const payload = this.notePayload();
        if (payload === this.savedNotes) {
            this.noteStatus = 'Notes saved';
            return;
        }
        if (this.notes.some(note => !note.title.trim())) {
            this.noteStatus = 'Add a title to save your notes.';
            return;
        }
        this.noteSaving = true;
        this.noteStatus = 'Saving notes…';
        try {
            const response = await fetch(this.editing, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify({ note_entries: JSON.parse(payload) }),
            });
            if (!response.ok || !(await response.json()).saved) throw new Error();
            this.savedNotes = payload;
            this.notesChanged = true;
            this.noteStatus = 'Notes saved';
        } catch {
            this.noteStatus = 'Notes not saved. Use Save changes to retry.';
        } finally {
            this.noteSaving = false;
            if (this.notePayload() !== payload) this.queueNotes();
        }
    },

    closeEditor() {
        if (this.saving || this.noteSaving) return;
        if (this.editing && this.notePayload() !== this.savedNotes && !confirm('Discard unsaved note changes?')) return;
        clearTimeout(this.noteTimer);
        this.$refs.editor.close();
        if (this.notesChanged) window.location.reload();
    },

    async save(form) {
        if (this.saving || this.noteSaving) return;
        clearTimeout(this.noteTimer);
        this.saving = true;
        this.error = '';
        let data = Object.fromEntries(new FormData(form));
        if (this.project) {
            data = { _token: data._token, name: this.title, goal: this.goal, url: this.link, is_active: this.active, type: this.type };
        } else {
            data.blocked = this.blocked;
            if (this.blocked) {
                data.blocked_reason = this.reason;
                data.follow_up_on = this.follow;
            }
            data.new_subtasks = this.newSubtasks.map(item => item.title.trim()).filter(Boolean);
        }
        data.note_entries = this.notes.map(({title, body}) => ({title, body}));
        if (this.editing) {
            if (this.converting) data.convert = true;
            if (!this.project && (this.home !== this.savedHome || this.$refs.destination.value !== this.savedPlan)) {
                data.todo_list_id = this.$refs.destination.selectedOptions[0].dataset.id;
                data.project_id = this.home || null;
            }
        } else {
            data.project_id = this.home || null;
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

// Point out open tasks that resemble the one being typed.
Alpine.data('similarTasks', url => {
    let timer;
    let latest = '';
    return {
        matches: [],
        check(value) {
            clearTimeout(timer);
            latest = value.trim();
            if (latest.length < 3) {
                this.matches = [];
                return;
            }
            const title = latest;
            timer = setTimeout(async () => {
                try {
                    const response = await fetch(`${url}?${new URLSearchParams({ title })}`, { headers: { Accept: 'application/json' } });
                    const matches = response.ok ? await response.json() : [];
                    if (title === latest) this.matches = matches;
                } catch {
                    this.matches = [];
                }
            }, 300);
        },
    };
});

Alpine.start();

document.querySelectorAll('[data-order]').forEach(container => {
    const today = container.hasAttribute('data-today-section');
    const sortable = Sortable.create(container, {
        group: today ? 'today' : undefined,
        animation: 140,
        handle: '.drag-handle',
        draggable: '[data-id]',
        async onEnd({ oldIndex, newIndex, to = container, item }) {
            const moved = to !== container;
            if (!moved && oldIndex === newIndex) return;
            const groups = today ? document.querySelectorAll('[data-today-section]') : [container];
            const payload = { ids: Sortable.get(to).toArray().map(Number) };
            if (moved) {
                payload.moved_id = Number(item.dataset.id);
                const action = item.querySelector('[data-switch-section]');
                action.value = container.dataset.todaySection;
                action.textContent = action.value === 'maybe' ? 'If time permits' : 'For sure';
            }
            groups.forEach(group => Sortable.get(group).option('disabled', true));
            try {
                const response = await fetch(to.dataset.order, {
                    method: 'PATCH',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify(payload),
                });
                if (response.status !== 204) throw new Error();
            } catch {
                alert('Could not save this order. Reloading the current list.');
                window.location.reload();
            } finally {
                groups.forEach(group => Sortable.get(group).option('disabled', false));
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
