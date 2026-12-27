<details class="relative shrink-0" x-data="{ above: false }"
    @click.outside="$el.open = false"
    @keydown.escape.stop="$el.open = false; $refs.trigger.focus()"
    @focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) $el.open = false"
    @toggle="if ($el.open) above = $el.getBoundingClientRect().bottom + $refs.panel.offsetHeight + 8 > window.innerHeight && $el.getBoundingClientRect().top > $refs.panel.offsetHeight">
    <summary x-ref="trigger" class="list-none cursor-pointer rounded-md px-2 py-1 text-stone-600 hover:bg-stone-100 [&::-webkit-details-marker]:hidden"
        aria-label="Actions for {{ $task->title }}" title="Task actions">•••</summary>
    <div x-ref="panel" class="absolute z-20 right-0 w-44 rounded-lg border border-stone-200 bg-[var(--paper)] p-1 shadow-lg"
        :class="above ? 'bottom-full mb-1' : 'top-full mt-1'">
        @if ($task->project_id && ($returnTo ?? null) === 'project')
            <form method="POST" action="{{ route('tasks.next-step', $task) }}" class="mb-1 pb-1 border-b border-stone-200">
                @csrf
                @method('PATCH')
                <button class="block w-full text-left text-sm rounded-md px-3 py-2 hover:bg-stone-100">{{ $task->is_next_step ? 'Unpin next step' : 'Make next step' }}</button>
            </form>
        @endif
        <form method="POST" action="{{ route('tasks.plan', $task) }}" aria-label="Move {{ $task->title }}">
            @csrf
            @method('PATCH')
            @include('lists.return-to')
            <p class="text-xs text-stone-500 px-3 py-1">Move to</p>
            @if ($task->list->system_key === 'today')
                <button name="destination" data-switch-section value="{{ $task->maybe_on ? 'today' : 'maybe' }}"
                    class="block w-full text-left text-sm rounded-md px-3 py-2 hover:bg-stone-100">{{ $task->maybe_on ? 'For sure' : 'Maybe' }}</button>
            @endif
            @foreach (\App\Models\TodoList::PLANNING as $key => $label)
                @continue($key === $task->list->system_key || ($key === 'inbox' && ! $task->list->system_key))
                <button name="destination" value="{{ $key }}"
                    class="block w-full text-left text-sm rounded-md px-3 py-2 hover:bg-stone-100">{{ $key === 'inbox' && $task->project_id ? 'Not planned' : $label }}</button>
            @endforeach
        </form>
        @if (isset($projectOptions) && $projectOptions->isNotEmpty())
            <form method="POST" action="{{ route('tasks.project', $task) }}" class="mt-1 border-t border-stone-200 px-3 py-2">
                @csrf
                @method('PATCH')
                <label class="text-xs text-stone-500">Project
                    <select name="project_id" class="td-input mt-1" onchange="this.form.requestSubmit()">
                        <option value="">No project</option>
                        @foreach ($projectOptions as $option)
                            <option value="{{ $option->id }}" @selected($task->project_id === $option->id)>{{ $option->name }}</option>
                        @endforeach
                        @if ($task->project_id && ! $projectOptions->contains('id', $task->project_id))
                            <option value="{{ $task->project_id }}" selected>{{ $task->project->name }}</option>
                        @endif
                    </select>
                </label>
            </form>
        @endif
        <details class="mt-1 pt-1 border-t border-stone-200">
            <summary class="cursor-pointer text-sm rounded-md px-3 py-2 hover:bg-stone-100">Defer</summary>
            <form method="POST" action="{{ route('tasks.defer', $task) }}">
                @csrf
                @method('PATCH')
                @include('lists.return-to')
                <button class="block w-full text-left text-sm rounded-md pl-6 pr-3 py-2 hover:bg-stone-100">2 weeks</button>
            </form>
        </details>
        <div class="mt-1 pt-1 border-t border-stone-200 [&_button]:w-full [&_button]:text-left [&_button]:px-3 [&_button]:py-2">
            @include('lists.delete-task')
        </div>
    </div>
</details>
