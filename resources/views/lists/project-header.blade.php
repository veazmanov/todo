<a href="{{ $project->containerUrl() }}" class="block text-sm text-stone-600 hover:underline truncate mb-5">
    ← {{ $project->parent?->title ?? $list->name }}
</a>
<div class="flex items-start gap-3 justify-between">
    <div class="min-w-0">
        <p class="text-xs font-semibold tracking-widest uppercase text-stone-500">
            {{ $project->isComplete() ? 'Completed project' : 'Project' }}
        </p>
        <h1 class="text-2xl font-semibold break-words">{{ $project->title }}</h1>
        @include('lists.tags', ['task' => $project])
    </div>
    @include('lists.details-button', ['task' => $project])
</div>
<section class="my-5 rounded-lg border border-stone-200 bg-stone-50 p-4">
    <h2 class="text-xs font-semibold uppercase tracking-widest text-stone-600">Goal</h2>
    <p class="mt-1 whitespace-pre-wrap break-words">{{ $project->goal ?: 'Use Edit to describe what success looks like.' }}</p>
</section>
@if ($project->notes)
    <p class="mb-5 text-sm whitespace-pre-wrap break-words text-stone-600">{{ $project->notes }}</p>
@endif
<div class="flex justify-between items-center gap-3 mb-2">
    <h2 class="text-sm font-semibold">Subtasks · {{ $completedTasks->count() }} of {{ $completedTasks->count() + $openTasks->count() }} done</h2>
    <form method="POST" action="{{ route('tasks.toggle', $project) }}">
        @csrf
        @method('PATCH')
        <button class="td-btn td-btn-ghost">{{ $project->isComplete() ? 'Reopen' : 'Finish project' }}</button>
    </form>
</div>
<progress class="w-full h-1.5 accent-stone-700 mb-5" aria-label="Subtasks completed"
    max="{{ max(1, $completedTasks->count() + $openTasks->count()) }}" value="{{ $completedTasks->count() }}"></progress>
