<x-app-layout>
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        <h1 class="text-2xl font-semibold mb-4">{{ $scheduled ? 'Scheduled' : 'Search' }}</h1>
        @if ($scheduled)
            <p class="text-sm text-stone-600 mb-4">These tasks stay hidden elsewhere until their reminder date.</p>
        @else
            <form action="{{ route('search') }}" class="mb-4">
                <input type="search" class="td-input" name="q" maxlength="500" value="{{ request('q') }}"
                    aria-label="Search" placeholder="Tasks, notes, lists or URLs">
            </form>
            @foreach ($matches as $match)
                <a class="td-sidebar-link" href="{{ $match->pageUrl() }}">List · {{ $match->name }}</a>
            @endforeach
        @endif
        @forelse ($tasks as $task)
            <div class="td-task-row">
                <div class="flex-1 min-w-0 break-words">
                    <div class="text-xs text-stone-600">
                        @if ($scheduled) {{ $task->remind_on }} · @endif
                        <a class="hover:underline" href="{{ $task->list->pageUrl() }}">{{ $task->list->name }}</a>
                        @if ($task->isComplete()) · Completed @endif
                    </div>
                    @if ($task->is_project)
                        <a class="font-semibold hover:underline" href="{{ $task->taskUrl() }}">Project · {{ $task->title }}</a>
                    @else
                        <a class="hover:underline {{ $task->isComplete() ? 'line-through' : '' }}" href="{{ $task->taskUrl() }}">{{ $task->title }}</a>
                    @endif
                    @if ($task->parent_id)
                        <a class="text-xs underline" href="{{ $task->containerUrl() }}">View parent</a>
                    @endif
                    @include('lists.url')
                </div>
                @include('lists.details-button')
            </div>
        @empty
            <p class="text-sm text-stone-600">{{ $scheduled ? 'No upcoming reminders.' : 'No matching tasks.' }}</p>
        @endforelse
        {{ $tasks->links() }}
    </div>
</x-app-layout>
