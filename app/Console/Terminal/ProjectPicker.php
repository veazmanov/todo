<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectPicker
{
    public function __construct(private Renderer $renderer, private Closure $readKey, private TaskBoard $board) {}

    public function go(): ?TodoList
    {
        $projects = $this->board->projects();
        $choice = $this->pick($projects);

        return is_string($choice) ? $this->board->createProject($choice) : $projects->firstWhere('id', $choice);
    }

    public function choose(Task|Idea $item, Collection $projects, callable $link): string
    {
        $choice = $this->pick($projects, $item);
        if ($choice === null || $choice === ($item->project_id ?? 0)) {
            return '';
        }
        if (is_string($choice)) {
            return DB::transaction(function () use ($choice, $item, $link) {
                $project = $this->board->createProject($choice);
                $link($item, $project->id);

                return 'Created and linked to '.$project->name;
            });
        }
        $link($item, $choice ?: null);

        return $choice ? 'Linked to '.$projects->firstWhere('id', $choice)->name : 'No project';
    }

    /** Return a project ID, zero to unlink, a new name, or null to cancel. */
    private function pick(Collection $projects, Task|Idea|null $item = null): int|string|null
    {
        $names = $projects->pluck('name', 'id');
        $current = $item->project_id ?? 0;
        $cursor = (int) $names->keys()->prepend(0)->search($current);
        $title = $item ? ($item instanceof Task ? 'Link task to project' : 'Link idea to project') : 'Go to project';
        $query = $item ? null : '';
        $action = $item ? 'Link' : 'Open';

        while (true) {
            $name = trim((string) $query);
            $options = $query === null
                ? collect([0 => 'No project'])->union($names)
                : $names->filter(fn ($label) => mb_stripos($label, $name) !== false)
                    ->sortBy(fn ($label) => mb_strtolower($label) === mb_strtolower($name) ? -1 : mb_stripos($label, $name));
            if ($name !== '' && ! $options->contains(fn ($label) => mb_strtolower($label) === mb_strtolower($name))) {
                $options->put(-1, '+ Create “'.$name.'”'.($item ? ' and link' : ''));
            }
            $ids = $options->keys();
            $labels = $options->map(fn ($name, $id) => $id === $current ? $name.'  (current)' : $name)->values();
            $footer = $query === null
                ? 'Type to filter   j/k Select   / Search   Enter Link   q Cancel'
                : "Tab Next   Backspace Edit   Enter $action   Esc Cancel";
            echo $this->renderer->screen($title, $labels, $cursor, $item?->title ?? 'Type a project name',
                [$query === null ? '' : 'Search: '.$query, $footer], 'No matching projects', fn ($name) => $name);

            $key = ($this->readKey)();
            if (in_array($key, [false, "\033", "\x03", "\x04"], true) || ($query === null && $key === KeyBindings::QUIT)) {
                return null;
            }
            if (in_array($key, ["\r", "\n"], true)) {
                if ($ids->isEmpty()) {
                    continue;
                }

                return $ids[$cursor] === -1 ? $name : $ids[$cursor];
            }
            if ($key === "\t") {
                $cursor = ($cursor + 1) % max(1, $ids->count());
            } elseif ($key === "\033[B" || ($query === null && $key === KeyBindings::NEXT)) {
                $cursor = max(0, min($ids->count() - 1, $cursor + 1));
            } elseif ($key === "\033[A" || ($query === null && $key === KeyBindings::PREVIOUS)) {
                $cursor = max(0, $cursor - 1);
            } elseif (in_array($key, ["\x7f", "\x08"], true)) {
                $query = $item && ($query === null || $query === '') ? null : mb_substr($query, 0, -1);
                $cursor = 0;
            } elseif (ord($key) >= 32) {
                $query = $query === null && $key === KeyBindings::SEARCH ? '' : $query.$key;
                $cursor = 0;
            }
        }
    }
}
