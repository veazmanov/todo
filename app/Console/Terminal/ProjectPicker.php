<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use App\Models\Task;
use Closure;
use Illuminate\Support\Collection;

class ProjectPicker
{
    public function __construct(private Renderer $renderer, private Closure $readKey) {}

    public function choose(Task|Idea $item, Collection $projects, callable $link): string
    {
        $names = $projects->pluck('name', 'id');
        $current = $item->project_id ?? 0;
        $cursor = (int) $names->keys()->prepend(0)->search($current);
        $title = $item instanceof Task ? 'Link task to project' : 'Link idea to project';
        $query = null;

        while (true) {
            $options = $query === null
                ? collect([0 => 'No project'])->union($names)
                : $names->filter(fn ($name) => mb_stripos($name, $query) !== false)
                    ->sortBy(fn ($name) => mb_stripos($name, $query));
            $ids = $options->keys();
            $labels = $options->map(fn ($name, $id) => $id === $current ? $name.'  (current)' : $name)->values();
            $footer = $query === null
                ? 'Type to filter   j/k Select   / Search   Enter Link   q Cancel'
                : 'Tab Next   Backspace Edit   Enter Link   Esc Cancel';
            echo $this->renderer->screen($title, $labels, $cursor, $item->title,
                [$query === null ? '' : 'Search: '.$query, $footer], 'No matching projects', fn ($name) => $name);

            $key = ($this->readKey)();
            if (in_array($key, [false, "\033", "\x03", "\x04"], true) || ($query === null && $key === KeyBindings::QUIT)) {
                return '';
            }
            if (in_array($key, ["\r", "\n"], true)) {
                if ($ids->isEmpty()) {
                    continue;
                }
                $id = $ids[$cursor] ?: null;
                if ($id === $item->project_id) {
                    return '';
                }
                $link($item, $id);

                return $id ? 'Linked to '.$names[$id] : 'No project';
            }
            if ($key === "\t") {
                $cursor = ($cursor + 1) % max(1, $ids->count());
            } elseif ($key === "\033[B" || ($query === null && $key === KeyBindings::NEXT)) {
                $cursor = max(0, min($ids->count() - 1, $cursor + 1));
            } elseif ($key === "\033[A" || ($query === null && $key === KeyBindings::PREVIOUS)) {
                $cursor = max(0, $cursor - 1);
            } elseif (in_array($key, ["\x7f", "\x08"], true)) {
                $query = $query === null || $query === '' ? null : mb_substr($query, 0, -1);
                $cursor = 0;
            } elseif (ord($key) >= 32) {
                $query = $query === null && $key === KeyBindings::SEARCH ? '' : $query.$key;
                $cursor = 0;
            }
        }
    }
}
