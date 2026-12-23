@if ($task->blocked)
    <span class="block text-xs mt-1 break-words">
        <span class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-900 font-semibold">Blocked</span>
        {{ $task->blocked_reason }}
        @if ($task->follow_up_on) · {{ $task->follow_up_on }} @endif
    </span>
@endif
