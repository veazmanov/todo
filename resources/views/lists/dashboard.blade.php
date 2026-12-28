<section class="mt-10" x-data="{ all: false }" aria-labelledby="projects-heading">
    <h2 id="projects-heading" class="text-lg font-semibold mb-3">Projects</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ($dashboard as $project)
            @php($next = $project->nextStep())
            <article class="td-project-card" @if ($loop->index >= 4) x-show="all" x-cloak @endif>
                <div class="flex items-baseline justify-between gap-3">
                    <h3 class="font-semibold min-w-0 truncate">
                        <a class="hover:underline" href="{{ $project->pageUrl() }}">{{ $project->name }}</a>
                    </h3>
                    <span class="text-xs shrink-0 text-stone-500">{{ $project->isEssay() ? 'Essay · ' : '' }}{{ $project->openProjectTasks->count() }} open</span>
                </div>
                <p class="mt-3 mb-1 text-xs text-stone-500">Next step</p>
                @if ($next)
                    <div class="flex items-start gap-2">
                        <form method="POST" action="{{ route('tasks.toggle', $next) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="return_to" value="today">
                            <button type="submit" class="td-checkbox" aria-label="Mark {{ $next->title }} done"></button>
                        </form>
                        @include('lists.delete-task', ['task' => $next, 'returnTo' => 'today'])
                        <a class="text-sm min-w-0 break-words hover:underline" href="{{ $project->pageUrl() }}">{{ $next->title }}</a>
                    </div>
                @else
                    <a class="text-sm text-stone-600 hover:underline" href="{{ $project->pageUrl() }}">
                        {{ $project->openProjectTasks->isEmpty() ? 'Add a next step' : 'Everything is blocked' }}
                    </a>
                @endif
            </article>
        @endforeach
    </div>
    @if ($dashboard->count() > 4)
        <button type="button" class="td-btn td-btn-ghost mt-3" @click="all = !all" :aria-expanded="all"
            x-text="all ? 'Show fewer' : 'Show all {{ $dashboard->count() }} projects'">Show all {{ $dashboard->count() }} projects</button>
    @endif
</section>
