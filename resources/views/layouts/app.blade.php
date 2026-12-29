
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.theme')
    <title>{{ config('app.name', 'To-Do') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body data-refresh-at="{{ now(\App\Models\Task::TIMEZONE)->addDay()->startOfDay()->getTimestampMs() }}"
    x-data="taskEditor" @keydown.window="shortcut($event)" x-init="$watch('sidebarOpen', open => { document.documentElement.style.overflow = open ? 'hidden' : '' })">
    <div class="flex min-h-screen">
        {{-- Mobile top bar: only shown below sm, gives access to the drawer --}}
        <div class="sm:hidden fixed top-0 inset-x-0 z-30 flex items-center justify-between px-4 py-3"
            style="background: var(--sidebar); border-bottom: 1px solid var(--line);">
            <button type="button" @click="sidebarOpen = true" aria-label="{{ __('Open menu') }}" class="p-1 -ml-1">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor" style="color: var(--ink);">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <span class="font-semibold text-sm truncate px-2" style="color: var(--ink);">
                {{ $activeList->name ?? (request()->routeIs('lists.overview') ? __('All projects') : config('app.name', 'To-Do')) }}
            </span>
            <button type="button" class="td-btn td-btn-solid" @click="capture()" aria-label="Quick capture">+</button>
        </div>

        {{-- Backdrop, mobile only --}}
        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/40 sm:hidden" style="display:none;" x-cloak></div>

        {{-- Sidebar / drawer --}}
        <aside
            class="td-sidebar w-64 shrink-0 flex flex-col p-4 fixed inset-y-0 left-0 z-50 transform -translate-x-full transition-transform duration-200 ease-in-out sm:static sm:flex sm:translate-x-0 sm:z-auto"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex items-center justify-between mb-6 px-1">
                <span class="font-semibold text-sm" style="color: var(--ink);">{{ config('app.name', 'To-Do') }}</span>

                <div class="flex items-center gap-3">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-xs" style="color: var(--ink-soft);">
                            {{ __('Log out') }}
                        </button>
                    </form>

                    <button type="button" @click="sidebarOpen = false" aria-label="{{ __('Close menu') }}" class="sm:hidden p-1">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" style="color: var(--ink-soft);">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="button" class="td-btn td-btn-solid mb-4" @click="capture()">
                + Quick capture <kbd class="ml-auto text-xs opacity-75" x-text="shortcutLabel"></kbd>
            </button>
            <form action="{{ route('search') }}" class="mb-3">
                <input x-ref="search" class="td-input" type="search" name="q" maxlength="500"
                    placeholder="Search  /" aria-label="Search tasks and projects" value="{{ request()->routeIs('search') ? request('q') : '' }}">
            </form>
            <nav class="flex-1 space-y-1 overflow-y-auto">
                @foreach ($planning as $plan)
                    <a href="{{ $plan->pageUrl() }}" class="td-sidebar-link {{ $activeList?->is($plan) ? 'is-active' : '' }}">
                        <span>{{ $plan->name }}</span>
                        <span class="text-xs">{{ $plan->open_tasks_count ?: '' }}</span>
                    </a>
                @endforeach
                <h2 class="px-3 pt-4 text-xs font-semibold text-stone-500">Projects</h2>
                <div class="pt-1" data-order="{{ route('lists.order') }}">
                    @foreach ($lists as $sidebarList)
                        <div class="flex items-center" data-id="{{ $sidebarList->id }}">
                            <button type="button" class="drag-handle" aria-label="Reorder {{ $sidebarList->name }}">⠿</button>
                            <a href="{{ route('lists.show', $sidebarList) }}"
                                @click="sidebarOpen = false"
                                class="td-sidebar-link flex-1 min-w-0 {{ ($activeList && $activeList->id === $sidebarList->id) ? 'is-active' : '' }}">
                                <span class="truncate">{{ $sidebarList->name }}</span>
                                <span class="text-xs" style="color: var(--ink-soft);">
                                    {{ $sidebarList->open_project_tasks_count ?: '' }}
                                </span>
                            </a>
                        </div>
                    @endforeach
                </div>
                <h2 class="px-3 pt-4 text-xs font-semibold text-stone-500">Views</h2>
                <a href="{{ route('lists.overview') }}"
                    @click="sidebarOpen = false"
                    class="td-sidebar-link {{ request()->routeIs('lists.overview') ? 'is-active' : '' }}">
                    <span>{{ __('All projects') }}</span>
                </a>
                <a class="td-sidebar-link {{ request()->routeIs('blocked') ? 'is-active' : '' }}" href="{{ route('blocked') }}">Blocked</a>
                <a class="td-sidebar-link {{ request()->routeIs('scheduled') ? 'is-active' : '' }}" href="{{ route('scheduled') }}">Scheduled</a>
                @foreach (['today' => 'Done today', 'this-week' => 'Done this week'] as $period => $label)
                    <a class="td-sidebar-link {{ request()->routeIs('done') && request()->route('period') === $period ? 'is-active' : '' }}" href="{{ route('done', $period) }}">{{ $label }}</a>
                @endforeach
                <a class="td-sidebar-link {{ request()->routeIs('review') ? 'is-active' : '' }}" href="{{ route('review') }}">Weekly review</a>
            </nav>

            <form method="POST" action="{{ route('lists.store') }}" class="mt-4 pt-4 border-t"
                style="border-color: var(--line);" x-data="{ open: false, name: '' }">
                @csrf
                <template x-if="!open">
                    <button type="button" @click="open = true"
                        class="td-sidebar-link w-full text-left">
                        + {{ __('New project') }}
                    </button>
                </template>
                <template x-if="open">
                    <div class="grid gap-2" @keydown.escape="open = false">
                        <input x-init="$nextTick(() => $el.focus())" type="text" name="name" x-model="name" required maxlength="255"
                            placeholder="{{ __('Project name') }}" aria-label="{{ __('Project name') }}" class="td-input">
                        <div class="flex gap-2">
                            @foreach (\App\Models\TodoList::TYPES as $type => $label)
                                <button name="type" value="{{ $type }}" class="td-btn td-btn-ghost flex-1">{{ $label }}</button>
                            @endforeach
                            <button type="button" class="td-btn td-btn-ghost" aria-label="Cancel" @click="open = false; name = ''">×</button>
                        </div>
                    </div>
                </template>
            </form>
            <div class="mt-4">
                @include('layouts.appearance')
            </div>
        </aside>

        <main class="flex-1 min-w-0 pt-14 sm:pt-0">
            @if ($due->isNotEmpty())
                <section class="mx-auto max-w-2xl px-6 sm:px-10 mt-6" aria-label="Due reminders">
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
                        <h2 class="font-semibold mb-1">Reminders · {{ $due->count() }}</h2>
                        @foreach ($due as $item)
                            <a class="block py-1 hover:underline break-words" href="{{ $item->taskUrl() }}">{{ $item->title }}</a>
                        @endforeach
                    </div>
                </section>
            @endif
            @if (session('move_error'))
                <p role="alert" class="mx-auto max-w-2xl px-6 sm:px-10 mt-6 text-sm">{{ session('move_error') }}</p>
            @endif
            {{ $slot }}
        </main>
    </div>
    @include('layouts.undo')
    @include('lists.editor')
</body>

</html>
