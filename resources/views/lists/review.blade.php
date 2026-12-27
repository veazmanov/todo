<x-app-layout>
    <div class="max-w-3xl mx-auto px-6 sm:px-10 py-10">
        <p class="text-sm text-stone-500 mb-1">{{ $period }}</p>
        <h1 class="text-2xl font-semibold">Weekly review</h1>
        <nav class="grid grid-cols-2 sm:grid-cols-4 gap-2 my-6" aria-label="Review sections">
            @foreach ($sections as $name => $items)
                <a class="rounded-lg p-3 bg-stone-50 hover:bg-stone-100 border border-stone-200"
                    href="#{{ Str::slug($name) }}">
                    <span class="text-xl font-semibold block">{{ $items->total() }}</span>
                    <span class="text-sm text-stone-600">{{ $name }}</span>
                </a>
            @endforeach
        </nav>
        @foreach ($sections as $name => $items)
            <section class="mb-8 scroll-mt-20" id="{{ Str::slug($name) }}">
                <h2 class="font-semibold">{{ $name }}</h2>
                <p class="text-sm text-stone-500 mb-2">
                    @switch($name)
                        @case('Completed') Finished in the last seven days. @break
                        @case('Inbox') Give each task a project, schedule it or turn it into a project. @break
                        @case('Projects') These projects have no open tasks. Pick a next step or finish the project. @break
                        @case('Stale tasks') Untouched for 30 days. Decide what still matters. @break
                    @endswitch
                </p>
                @forelse ($items as $task)
                    @if ($name === 'Projects')
                        <a class="td-task-row hover:underline" href="{{ $task->pageUrl() }}">{{ $task->name }}</a>
                        @continue
                    @endif
                    <div class="td-task-row">
                        <div class="min-w-0 flex-1">
                            <a class="break-words hover:underline" href="{{ $task->taskUrl() }}">{{ $task->title }}</a>
                            <p class="text-xs text-stone-500">
                                @include('lists.location')
                                @if ($task->completed_at) · {{ $task->completed_at->timezone(\App\Models\Task::TIMEZONE)->format('j M') }} @endif
                            </p>
                        </div>
                        @include('lists.details-button')
                    </div>
                @empty
                    <p class="text-sm text-stone-500 py-2">{{ $name === 'Completed' ? 'No completions yet.' : 'All clear.' }}</p>
                @endforelse
                {{ $items->fragment(Str::slug($name))->links() }}
            </section>
        @endforeach
    </div>
</x-app-layout>
