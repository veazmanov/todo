<dialog x-ref="editor" aria-labelledby="editor-heading" @cancel="if (saving) $event.preventDefault()"
    class="w-full max-w-lg rounded-xl p-0 shadow-xl backdrop:bg-black/30 text-[var(--ink)]"
    :class="editing ? 'ml-auto mr-0 h-dvh max-h-full rounded-none' : 'max-w-[min(32rem,94vw)]'">
    <form @submit.prevent="save($el)" class="p-6 flex flex-col gap-5">
        @csrf
        <div class="flex items-center justify-between">
            <h2 id="editor-heading" class="text-lg font-semibold" x-text="editing ? 'Task details' : 'Quick capture'"></h2>
            <button type="button" class="td-btn td-btn-ghost" aria-label="Close" :disabled="saving"
                @click="$refs.editor.close()">×</button>
        </div>
        <label class="text-sm">Title
            <input x-ref="title" x-model="title" name="title" required maxlength="255" autofocus
                placeholder="What’s on your mind?" class="td-input mt-2">
        </label>
        <label class="text-sm">Notes
            <textarea name="notes" x-model="notes" maxlength="2000" :rows="editing ? 12 : 4"
                placeholder="Add context, links or ideas…" class="td-input mt-2 resize-y"></textarea>
        </label>
        <label x-show="!editing" class="text-sm">Save to
            <select x-ref="destination" class="td-input mt-2">
                <option value="{{ route('tasks.store', $inbox) }}">Inbox</option>
                @foreach ($lists as $destination)
                    <option value="{{ route('tasks.store', $destination) }}">List · {{ $destination->name }}</option>
                @endforeach
            </select>
        </label>
        <p x-show="error" x-text="error" role="alert" class="td-error"></p>
        <div class="flex justify-end gap-2">
            <button type="button" class="td-btn td-btn-ghost" :disabled="saving" @click="$refs.editor.close()">Cancel</button>
            <button type="submit" class="td-btn td-btn-solid" :disabled="saving"
                x-text="saving ? 'Saving…' : (editing ? 'Save changes' : 'Add task')"></button>
        </div>
    </form>
</dialog>
