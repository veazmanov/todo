<x-app-layout>
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        <p class="mb-1 text-sm text-stone-500">{{ $dates }}</p>
        <h1 class="text-2xl font-semibold mb-6">{{ $title }} <span class="text-base text-stone-500">{{ $total }}</span></h1>
        @if ($finishedProjects->isNotEmpty())
            <section class="mb-8">
                <h2 class="font-semibold mb-2">Finished projects</h2>
                @foreach ($finishedProjects as $finished)
                    <a class="td-task-row hover:underline" href="{{ $finished->pageUrl() }}">{{ $finished->name }}</a>
                @endforeach
            </section>
        @endif
        @forelse ($days as $day => $tasks)
            <section class="mb-8">
                @if ($showDays)
                    <h2 class="font-semibold mb-2">{{ $day }} <span class="text-sm font-normal text-stone-500">{{ $tasks->count() }}</span></h2>
                @endif
                @foreach ($tasks as $task)
                    <div class="td-task-row">
                        <div class="flex-1 min-w-0 break-words">
                            <div class="text-xs text-stone-600 mb-1">
                                {{ $task->completed_at->timezone(\App\Models\Task::TIMEZONE)->format('H:i') }} ·
                                @include('lists.location')
                            </div>
                            <a class="hover:underline" href="{{ $task->taskUrl() }}">{{ $task->title }}</a>
                        </div>
                        @include('lists.details-button')
                    </div>
                @endforeach
            </section>
        @empty
            <p class="text-sm text-stone-600">Nothing completed yet. Tasks you tick off will show up here.</p>
        @endforelse
    </div>
</x-app-layout>
