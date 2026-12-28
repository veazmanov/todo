@if (session('undo_message'))
    <div x-data="{ open: true, timer: null, start() { this.timer = setTimeout(() => this.open = false, 10000) } }" x-init="start()" x-show="open"
        @mouseenter="clearTimeout(timer)" @mouseleave="start()" @focusin="clearTimeout(timer)" role="status"
        class="fixed bottom-4 inset-x-4 z-30 mx-auto flex max-w-md items-center gap-3 rounded-lg border border-stone-200 bg-[var(--paper)] px-4 py-3 text-sm shadow-lg">
        <span class="min-w-0 flex-1 truncate">{{ session('undo_message') }}</span>
        <form method="POST" action="{{ route('undo') }}">
            @csrf
            <input type="hidden" name="undo" value="{{ session('undo.id') }}">
            <button class="font-semibold underline">Undo</button>
        </form>
        <button type="button" class="td-dismiss" aria-label="Close message" @click="open = false">×</button>
    </div>
@endif
