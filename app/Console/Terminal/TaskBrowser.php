<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use Closure;

class TaskBrowser
{
    public function __construct(private Renderer $renderer, private Closure $readKey, private TaskShell $shell) {}

    public function search(): void
    {
        $query = $this->renderer->ask('Search tasks, projects and ideas');
        if ($query === '') {
            return;
        }
        $rows = $this->shell->search($query);
        $cursor = 0;
        while (true) {
            echo $this->renderer->screen("Search · $query", $rows, $cursor, '', [' j/k Select   Enter Inspect   q Back'], 'No matches', TaskShell::describe(...));
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::QUIT, "\033"], true)) {
                return;
            }
            if ($key === KeyBindings::OPEN && $rows->isNotEmpty()) {
                $this->inspect($rows[$cursor]);
            }
            $cursor = $this->navigate($key, $cursor, $rows->count());
        }
    }

    private function navigate(string $key, int $cursor, int $count): int
    {
        $step = match ($key) {
            KeyBindings::NEXT, "\033[B" => 1,
            KeyBindings::PREVIOUS, "\033[A" => -1,
            default => 0,
        };

        return max(0, min($cursor + $step, $count - 1));
    }

    public function schedule(Task $task): ?string
    {
        $options = collect(KeyBindings::scheduleLabels((bool) $task->project_id))
            ->map(fn ($label, $keys) => $keys[1].'    '.$label)->values();
        echo $this->renderer->screen('Schedule', $options, null, $task->title, ['Press a key   Esc Cancel'], '', fn ($label) => $label);
        $key = KeyBindings::SCHEDULE.($this->readKey)();

        return isset(KeyBindings::MOVES[$key]) ? $key : null;
    }

    public function help(array $commands): void
    {
        $commands = ['j/k' => 'Select', ':' => 'Command palette'] + $commands;
        if (! isset($commands[KeyBindings::SEARCH])) {
            $commands['/'] = 'Search tasks, projects and ideas';
        }
        unset($commands[KeyBindings::GLOBAL_SEARCH]);
        $labels = collect($commands)->map(fn ($label, $key) => str_pad($key, 8).$label)->values();
        $cursor = 0;
        while (true) {
            echo $this->renderer->screen('Keyboard shortcuts', $labels, $cursor, '', ['j/k Scroll   ? Close   q Back'], '', fn ($line) => $line);
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::OPEN, KeyBindings::QUIT, "\033", '?'], true)) {
                return;
            }
            $cursor = $this->navigate($key, $cursor, $labels->count());
        }
    }

    public function inspect(Task|Idea|TodoList $row): void
    {
        $text = self::details($row);
        $cursor = 0;
        $lines = $this->renderer->wrap($text);
        while (true) {
            echo $this->renderer->screen('Inspector', $lines, $cursor, '', [' j/k Scroll   Enter or q Back'], '', fn ($line) => $line);
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::OPEN, KeyBindings::QUIT, "\033"], true)) {
                return;
            }
            $cursor = $this->navigate($key, $cursor, $lines->count());
        }
    }

    public static function details(Task|Idea|TodoList $row): string
    {
        $parts = [TaskShell::describe($row)];
        if ($row instanceof Idea) {
            $parts[] = $row->project?->name;
            $parts[] = $row->notes;
            $notes = [];
        } elseif ($row instanceof Task) {
            $parts[] = 'List · '.$row->list->name;
            $parts[] = $row->blocked_reason;
            $parts[] = $row->url;
            $notes = $row->noteEntries();
            $children = $row->subtasks;
            if ($children->isNotEmpty()) {
                $parts[] = "Subtasks\n".$children->map(fn (Task $task) => ($task->isComplete() ? '[x] ' : '[ ] ').$task->title)->implode("\n");
            }
        } else {
            $parts[] = $row->goal;
            $parts[] = $row->url;
            $notes = $row->note_entries ?? [];
            $parts[] = $row->openProjectTasks->pluck('title')->implode("\n");
        }
        if ($row->tags) {
            $parts[] = '#'.implode(' #', $row->tags);
        }
        foreach ($notes as $note) {
            $parts[] = $note['title']."\n".($note['body'] ?? '');
        }

        return implode("\n\n", array_filter($parts, fn ($part) => $part !== null && $part !== ''));
    }

    public function palette(array $actions): ?string
    {
        $query = '';
        $cursor = 0;
        while (true) {
            $matches = collect($actions)->filter(fn ($name) => mb_stripos($name, $query) !== false);
            $labels = $matches->map(fn ($name, $key) => "$key   $name")->values();
            echo $this->renderer->screen("Commands · $query", $labels, $cursor, '',
                [' Type to filter   Tab Next   Enter Run   Esc Cancel'], 'No matches', fn ($line) => $line);
            $key = ($this->readKey)();
            if (in_array($key, [false, "\033", "\x03", "\x04"], true)) {
                return null;
            }
            if ($key === "\r" || $key === "\n") {
                return $matches->keys()->get($cursor);
            }
            if ($key === "\t") {
                $cursor = ($cursor + 1) % max(1, $matches->count());
            } elseif (in_array($key, ["\033[A", "\033[B"], true)) {
                $cursor = $this->navigate($key, $cursor, $matches->count());
            } elseif (in_array($key, ["\x7f", "\x08"], true)) {
                $query = mb_substr($query, 0, -1);
                $cursor = 0;
            } elseif (ord($key) >= 32) {
                $query .= $key;
                $cursor = 0;
            }
        }
    }
}
