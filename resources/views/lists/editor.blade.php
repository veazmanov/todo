<dialog x-ref="editor" aria-labelledby="editor-heading" @cancel.prevent="closeEditor()"
    class="w-full p-0 shadow-xl backdrop:bg-black/30 text-[var(--ink)]"
    :class="expanded ? 'm-0 max-w-none h-dvh max-h-none' : (editing ? 'ml-auto mr-0 max-w-2xl h-dvh max-h-full' : 'rounded-xl max-w-[min(32rem,94vw)]')">
    <form @submit.prevent="save($el)" class="p-5 sm:p-6 flex flex-col gap-5" :class="expanded && 'max-w-4xl mx-auto'">
        @csrf
        <div class="flex items-center justify-between">
            <h2 id="editor-heading" class="text-lg font-semibold" x-text="project ? 'Project details' : (converting ? 'Create project' : (editing ? 'Task details' : 'Quick capture'))"></h2>
            <button type="button" class="td-btn td-btn-ghost ml-auto mr-2" :aria-pressed="expanded"
                @click="expanded = !expanded" x-text="expanded ? 'Restore' : 'Full screen'"></button>
            <button type="button" class="td-btn td-btn-ghost" aria-label="Close" :disabled="saving || noteSaving"
                @click="closeEditor()">×</button>
        </div>
        <label class="text-sm">Title
            <input x-ref="title" x-model="title" name="title" required maxlength="255" autofocus
                placeholder="What’s on your mind?" class="td-input mt-2">
        </label>
        <div class="-mt-3" x-data="similarTasks('{{ route('tasks.similar') }}')" x-effect="check(editing ? '' : title)" x-show="matches.length">
            @include('lists.similar')
        </div>
        <button type="button" class="td-btn td-btn-ghost self-start" x-show="editing && !project"
            @click="converting = !converting; if (converting) $nextTick(() => $refs.goal.focus())"
            x-text="converting ? 'Keep as task' : 'Convert to project'"></button>
        <label x-show="converting || (project && (type !== 'essay' || goal))" class="text-sm font-semibold">Goal
            <textarea name="goal" x-ref="goal" x-model="goal" rows="3" maxlength="2000"
                :disabled="!project && !converting" placeholder="What should be true when this project is finished?"
                class="td-input mt-2 resize-y font-normal"></textarea>
        </label>
        <section x-show="!project">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-sm">
                    <span x-show="!editing">Subtasks</span>
                    <a x-show="editing" :href="taskPage" target="_blank" rel="noopener" class="hover:underline">View subtasks ↗</a>
                </h3>
                <button type="button" class="td-btn td-btn-ghost" @click="addSubtask()">+ Add subtask</button>
            </div>
            <div x-ref="subtasks">
                <template x-for="(subtask, index) in newSubtasks" :key="subtask.key">
                    <div class="flex items-center gap-2 mt-2">
                        <input class="td-input min-w-0" x-model="subtask.title" maxlength="255"
                            aria-label="New subtask" placeholder="Next step…" @keydown.enter.prevent="if (subtask.title.trim()) addSubtask()">
                        <button type="button" class="text-xs text-stone-600" @click="newSubtasks.splice(index, 1)">Remove</button>
                    </div>
                </template>
            </div>
        </section>
        <label class="text-sm" x-show="!project || type !== 'essay' || link">URL
            <input type="url" name="url" x-model="link" maxlength="2048" placeholder="https://…" class="td-input mt-2">
        </label>
        <section>
            <div class="flex items-center justify-between mb-2">
                <h3 class="font-semibold text-sm">Notes</h3>
                <button type="button" class="td-btn td-btn-ghost" @click="addNote()">+ Add note</button>
            </div>
            <p x-show="editing" class="mb-2 text-xs text-stone-600" role="status" x-text="noteStatus || 'Titled notes save automatically. Use Save changes for other edits.'"></p>
            <div x-ref="notes" @input="queueNotes()" class="space-y-3">
                <template x-for="(note, index) in notes" :key="note.key">
                    <article class="rounded-lg border border-stone-200 p-3">
                        <div class="flex items-center gap-2">
                            <input required maxlength="255" class="td-input-plain font-semibold min-w-0"
                                aria-label="Note title" placeholder="Note title" x-model="note.title">
                            <button type="button" class="text-xs text-stone-500 hover:text-red-700"
                                @click="if ((!note.title && !note.body) || confirm('Remove this note?')) { notes.splice(index, 1); queueNotes() }">Remove</button>
                        </div>
                        <textarea aria-label="Note body" x-model="note.body" maxlength="20000" :rows="expanded ? 18 : 10"
                            placeholder="Write a note…" class="td-input mt-2 resize-y"></textarea>
                    </article>
                </template>
            </div>
        </section>
        <section x-show="!complete && !project" class="rounded-lg border border-stone-200 p-3 text-sm space-y-3">
            <label class="flex items-center gap-2 font-semibold">
                <input type="checkbox" x-model="blocked"> Blocked
            </label>
            <div x-show="blocked" class="space-y-3">
                <label class="block">Waiting for
                    <input class="td-input mt-2" x-model="reason" maxlength="255" placeholder="A reply, approval, or another task…">
                </label>
                <label class="block">Follow up on
                    <input class="td-input mt-2" type="date" x-model="follow">
                </label>
                <p class="text-xs">Optional. The date highlights this task in Blocked without sending an email.</p>
            </div>
        </section>
        <div class="grid gap-4 sm:grid-cols-2" x-show="!project">
            <label class="text-sm">Project
                <select x-model="home" class="td-input mt-2">
                    <option value="">No project</option>
                    @foreach ($lists as $destination)
                        <option value="{{ $destination->id }}">{{ $destination->name }}</option>
                    @endforeach
                    @if ($activeList && ! $activeList->system_key && ! $lists->contains('id', $activeList->id))
                        <option value="{{ $activeList->id }}">{{ $activeList->name }}</option>
                    @endif
                </select>
            </label>
            <label class="text-sm">Plan for
                <select x-ref="destination" data-default="{{ request()->routeIs('planning') ? $activeList->id : $inbox->id }}"
                    data-project="{{ $activeList && ! $activeList->system_key ? $activeList->id : '' }}" class="td-input mt-2">
                    <option data-id="{{ $inbox->id }}" value="{{ route('tasks.store', $inbox) }}" x-text="home ? 'Not planned' : 'Inbox'">Inbox</option>
                    @foreach ($planning->except('inbox') as $plan)
                        <option data-id="{{ $plan->id }}" value="{{ route('tasks.store', $plan) }}">{{ $plan->name }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label class="text-sm" x-show="project">Type
            <select x-model="type" class="td-input mt-2">
                @foreach (\App\Models\TodoList::TYPES as $type => $label)
                    <option value="{{ $type }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 text-sm" x-show="project">
            <input type="checkbox" x-model="active"> Show on Today
        </label>
        <div class="rounded-lg bg-stone-50 p-3 text-sm space-y-2" x-show="!project">
            <label class="block">Remind me on
                <input type="date" name="remind_on" x-model="remindOn" class="td-input mt-2">
            </label>
            <p class="text-xs text-stone-600">Hidden until this date, except in Scheduled and Blocked. Amsterdam time.</p>
            <div class="flex justify-between gap-2" x-show="remindOn">
                <label><input type="checkbox" name="email_reminder" value="1" x-model="emailReminder" :disabled="!remindOn">
                    Email me at 09:00</label>
                <button type="button" class="underline" @click="remindOn = ''; emailReminder = false">Clear</button>
            </div>
        </div>
        <p x-show="error" x-text="error" role="alert" class="td-error"></p>
        <div class="flex justify-end gap-2 sticky bottom-0 bg-[var(--paper)] py-2">
            <button type="button" class="td-btn td-btn-ghost" :disabled="saving || noteSaving" @click="closeEditor()">Close</button>
            <button type="submit" class="td-btn td-btn-solid" :disabled="saving || noteSaving"
                x-text="saving ? 'Saving…' : (converting ? 'Create project' : (editing ? 'Save changes' : 'Add task'))"></button>
        </div>
    </form>
</dialog>
