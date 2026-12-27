<div x-data="similarTasks('{{ route('tasks.similar') }}')">
<form method="POST" action="{{ isset($project) ? route('projects.store', [$list, $project]) : route('tasks.store', $list) }}" class="mb-6 flex items-center gap-2">
    @csrf
    @if ($maybe)
        <input type="hidden" name="maybe" value="1">
    @endif
    <input type="text" name="title" required @input="check($event.target.value)" maxlength="255" value="{{ (bool) old('maybe') === $maybe ? old('title') : '' }}"
        @if (session('task_added') && (session('task_added') === 'maybe') === $maybe && ($list->system_key || isset($project))) autofocus @endif
        placeholder="{{ isset($project) ? 'Add a subtask…' : ($maybe ? 'What might you do today?' : ($list->system_key === 'today' ? 'What do you need to do today?' : 'Add a task…')) }}"
        class="td-input-plain text-base min-w-0" style="border-bottom: 1px solid var(--line);">
    @if (! isset($project) && $projectOptions->isNotEmpty())
        <select name="project_id" aria-label="Project" class="td-input !w-32 shrink-0">
            <option value="">No project</option>
            @foreach ($projectOptions as $option)
                <option value="{{ $option->id }}" @selected($option->id === (int) (session('task_added') === ($maybe ? 'maybe' : 'default') ? session('task_project') : ((bool) old('maybe') === $maybe ? old('project_id') : 0)))>{{ $option->name }}</option>
            @endforeach
        </select>
    @endif
    @if ($list->system_key || isset($project))
        <button class="td-btn td-btn-solid" type="submit">Add</button>
    @endif
</form>
@include('lists.similar', ['class' => '-mt-4 mb-4'])
</div>
@if ((bool) old('maybe') === $maybe)
@error('title')
    <p class="td-error -mt-4 mb-4">{{ $message }}</p>
@enderror
@endif

<div @if (!isset($project) && $list->system_key === 'today') data-today-section="{{ $maybe ? 'maybe' : 'today' }}" @endif
    data-order="{{ isset($project) ? route('projects.order', [$list, $project]) : route('tasks.order', $maybe ? [$list, 'maybe' => 1] : $list) }}">
    @foreach ($openTasks as $task)
        @include('lists.task-row')
    @endforeach
    @if ($openTasks->isEmpty() && (isset($project) || $list->system_key !== 'today'))
        <p class="text-sm py-6" style="color: var(--ink-soft);">
            {{ __('Nothing here yet — add your first task above.') }}
        </p>
    @endif
</div>
