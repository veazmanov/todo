<x-app-layout>
    <div class="max-w-2xl mx-auto px-6 sm:px-10 py-10">
        <h1 class="text-2xl font-semibold">Blocked <span class="text-base text-stone-500">{{ $tasks->total() }}</span></h1>
        <p class="text-sm text-stone-600 mt-2 mb-6">Waiting across all lists and projects. Earliest follow-ups first.</p>
        @forelse ($tasks as $task)
            <div class="td-task-row">
                <div class="flex-1 min-w-0 break-words">
                    <div class="text-xs text-stone-600 mb-1">
                        <a class="hover:underline" href="{{ $task->list->pageUrl() }}">{{ $task->list->name }}</a>
                        @if ($task->parent)
                            / <a class="hover:underline" href="{{ $task->containerUrl() }}">{{ $task->parent->title }}</a>
                        @endif
                    </div>
                    <a class="font-semibold hover:underline" href="{{ $task->taskUrl() }}">{{ $task->title }}</a>
                    @if ($task->blocked_reason)
                        <p class="text-sm mt-1">{{ $task->blocked_reason }}</p>
                    @endif
                    <div class="text-xs mt-2">
                        @if (! $task->follow_up_on)
                            <span class="text-stone-500">No follow-up date</span>
                        @elseif ($task->follow_up_on < $today)
                            <span class="rounded bg-red-100 text-red-900 font-semibold px-2 py-1">Overdue · {{ $task->follow_up_on }}</span>
                        @elseif ($task->follow_up_on === $today)
                            <span class="rounded bg-amber-100 text-amber-900 font-semibold px-2 py-1">Follow up today</span>
                        @else
                            Follow up {{ $task->follow_up_on }}
                        @endif
                    </div>
                </div>
                @include('lists.details-button')
            </div>
        @empty
            <p class="text-sm">Nothing is blocked. Open a task’s details and check Blocked to track it here.</p>
        @endforelse
        {{ $tasks->links() }}
    </div>
</x-app-layout>
