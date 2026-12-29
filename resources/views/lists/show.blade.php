<x-app-layout :active-list="$list">
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        @if (isset($project))
            @include('lists.project-header')
        @else
            @if ($list->isToday())
                <p class="mb-1 text-sm text-stone-500">{{ now(\App\Models\Task::TIMEZONE)->format('l, j F') }}</p>
            @endif
            <h1 class="text-2xl font-semibold mb-6">{{ $list->name }}</h1>
            @if (session('moved_to'))
                <p role="status" class="mb-3 text-sm text-stone-600">Moved to {{ session('moved_to') }}.</p>
            @endif
        @endif

        @if (!isset($project) && $list->isToday())
            <section>
                <h2 class="text-lg font-semibold mb-2">For sure</h2>
                @include('lists.open-tasks', ['openTasks' => $openTasks->whereNull('maybe_on'), 'maybe' => false])
            </section>
            <section class="mt-8">
                <h2 class="text-lg font-semibold">{{ \App\Enums\PlanningDestination::Maybe->label() }}</h2>
                <p class="text-sm text-stone-500 mb-3">Unfinished tasks return to their project or Inbox at midnight.</p>
                @include('lists.open-tasks', ['openTasks' => $openTasks->whereNotNull('maybe_on'), 'maybe' => true])
            </section>
        @else
            @include('lists.open-tasks', ['maybe' => false])
        @endif

        @include('lists.completed-tasks')
        @if (! isset($project) && $dashboard->isNotEmpty())
            @include('lists.dashboard')
        @endif
    </div>
</x-app-layout>
