<dialog x-ref="editor" aria-labelledby="editor-heading" @cancel="if (saving) $event.preventDefault()"
    class="w-full max-w-lg rounded-xl p-0 shadow-xl backdrop:bg-black/30 text-[var(--ink)]"
    :class="editing ? 'ml-auto mr-0 h-dvh max-h-full rounded-none' : 'max-w-[min(32rem,94vw)]'">
    <form @submit.prevent="save($el)" class="p-6 flex flex-col gap-5">
        @csrf
        <div class="flex items-center justify-between">
            <h2 id="editor-heading" class="text-lg font-semibold" x-text="project ? 'Project details' : (converting ? 'Create project' : (editing ? 'Task details' : 'Quick capture'))"></h2>
            <button type="button" class="td-btn td-btn-ghost" aria-label="Close" :disabled="saving"
                @click="$refs.editor.close()">×</button>
        </div>
        <label class="text-sm">Title
            <input x-ref="title" x-model="title" name="title" required maxlength="255" autofocus
                placeholder="What’s on your mind?" class="td-input mt-2">
        </label>
        <button type="button" class="td-btn td-btn-ghost self-start" x-show="editing && !project"
            @click="converting = !converting; if (converting) $nextTick(() => $refs.goal.focus())"
            x-text="converting ? 'Keep as task' : 'Convert to project'"></button>
        <label x-show="project || converting" class="text-sm font-semibold">Goal
            <textarea name="goal" x-ref="goal" x-model="goal" rows="3" maxlength="2000"
                :disabled="!project && !converting" placeholder="What should be true when this project is finished?"
                class="td-input mt-2 resize-y font-normal"></textarea>
        </label>
        <label class="text-sm">Notes
            <textarea name="notes" x-model="notes" maxlength="2000" :rows="editing ? 5 : 3"
                placeholder="Add context, links or ideas…" class="td-input mt-2 resize-y"></textarea>
        </label>
        <label class="text-sm">Tags
            <input name="tags" x-model="tags" maxlength="500" class="td-input mt-2" placeholder="work, teaching">
        </label>
        <label class="text-sm">Save to
            <select x-ref="destination" class="td-input mt-2">
                <option data-id="{{ $inbox->id }}" value="{{ route('tasks.store', $inbox) }}">Inbox</option>
                @foreach ($lists as $destination)
                    <option data-id="{{ $destination->id }}" value="{{ route('tasks.store', $destination) }}">List · {{ $destination->name }}</option>
                @endforeach
            </select>
        </label>
        <div class="rounded-lg bg-stone-50 p-3 text-sm space-y-2">
            <label class="block">Remind me on
                <input type="date" name="remind_on" x-model="remindOn" class="td-input mt-2">
            </label>
            <p class="text-xs text-stone-600">Hidden until this date, except in Scheduled. Amsterdam time.</p>
            <div class="flex justify-between gap-2" x-show="remindOn">
                <label><input type="checkbox" name="email_reminder" value="1" x-model="emailReminder" :disabled="!remindOn">
                    Email me at 09:00</label>
                <button type="button" class="underline" @click="remindOn = ''; emailReminder = false">Clear</button>
            </div>
        </div>
        <p x-show="error" x-text="error" role="alert" class="td-error"></p>
        <div class="flex justify-end gap-2">
            <button type="button" class="td-btn td-btn-ghost" :disabled="saving" @click="$refs.editor.close()">Cancel</button>
            <button type="submit" class="td-btn td-btn-solid" :disabled="saving"
                x-text="saving ? 'Saving…' : (converting ? 'Create project' : (editing ? 'Save changes' : 'Add task'))"></button>
        </div>
    </form>
</dialog>
