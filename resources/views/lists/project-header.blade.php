<a href="{{ $project->containerUrl() }}" class="block text-sm text-stone-600 hover:underline truncate mb-5">
    ← {{ $project->parent?->title ?? $list->name }}
</a>
<div class="flex items-start gap-3 justify-between mb-5">
    <div class="min-w-0">
        <p class="text-xs font-semibold tracking-widest uppercase text-stone-500">
            {{ $project->isComplete() ? 'Completed ' : '' }}{{ $project->is_project ? 'Project' : 'Task' }}
        </p>
        <h1 class="text-2xl font-semibold break-words">{{ $project->title }}</h1>
        @include('lists.block-status', ['task' => $project])
        @include('lists.url', ['task' => $project])
    </div>
    @include('lists.details-button', ['task' => $project])
</div>
@if ($project->is_project)
<section class="my-5 rounded-lg border border-stone-200 bg-stone-50 p-4">
    <h2 class="text-xs font-semibold uppercase tracking-widest text-stone-600">Goal</h2>
    <p class="mt-1 whitespace-pre-wrap break-words">{{ $project->goal ?: 'Use Edit to describe what success looks like.' }}</p>
</section>
@endif
@foreach ($project->noteEntries() as $note)
    <details class="mb-4 border-b border-stone-200 pb-3 text-sm">
        <summary class="cursor-pointer font-semibold break-words">{{ $note['title'] }}</summary>
        <p class="mt-2 whitespace-pre-wrap break-words text-stone-600">{{ $note['body'] ?? '' }}</p>
    </details>
@endforeach
<div class="flex justify-between items-center gap-3 mb-2">
    <h2 class="text-sm font-semibold">Subtasks · {{ $completedTasks->count() }} of {{ $completedTasks->count() + $openTasks->count() }} done</h2>
    <form method="POST" action="{{ route('tasks.toggle', $project) }}">
        @csrf
        @method('PATCH')
        <button class="td-btn td-btn-ghost">{{ $project->isComplete() ? 'Reopen' : ($project->is_project ? 'Finish project' : 'Mark done') }}</button>
    </form>
</div>
<progress class="w-full h-1.5 accent-stone-700 mb-5" aria-label="Subtasks completed"
    max="{{ max(1, $completedTasks->count() + $openTasks->count()) }}" value="{{ $completedTasks->count() }}"></progress>
