import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('taskEditor', () => ({
    sidebarOpen: false,
    shortcutLabel: /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘ K' : 'Ctrl K',
    editing: false,
    title: '',
    notes: '',
    error: '',
    saving: false,

    shortcut(event) {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (!this.$refs.editor.open) this.capture();
        }
    },

    capture() {
        this.$refs.destination.selectedIndex = 0;
        this.editTask({ title: '', notes: '', url: null });
    },

    editTask({ title, notes, url }) {
        this.sidebarOpen = false;
        this.editing = url;
        this.title = title;
        this.notes = notes;
        this.error = '';
        this.$nextTick(() => {
            this.$refs.editor.showModal();
            this.$refs.title.focus();
        });
    },

    async save(form) {
        if (this.saving) return;
        this.saving = true;
        this.error = '';
        const data = new FormData(form);
        if (this.editing) data.set('_method', 'PATCH');

        try {
            const response = await fetch(this.editing || this.$refs.destination.value, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
            });
            const result = await response.json();
            if (response.ok && result.saved) {
                window.location.reload();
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
