<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TaskBrowser
{
    public function __construct(private Renderer $renderer, private Closure $readKey, private TaskShell $shell) {}

    public function search(): void
    {
        $query = $this->renderer->ask('Search tasks, projects and ideas');
        if ($query === '') {
            return;
        }
        $this->results("Search · $query", fn () => $this->shell->search($query));
    }

    public function agent(): void
    {
        (new AgentSession)->run($this->shell, embedded: true);
    }

    public function reminders(NoteEditor $editor): void
    {
        $this->results('Reminders', $this->shell->reminders(...), $editor);
    }

    private function results(string $title, Closure $load, ?NoteEditor $editor = null): void
    {
        $rows = $load();
        $cursor = 0;
        $message = '';
        while (true) {
            $footer = $editor ? 'A AI   R Refresh   q Back' : 'R Refresh   q Back';
            if ($rows->isNotEmpty()) {
                $footer = ($editor ? 'n Notes   ' : '').'j/k Select   Enter Inspect   '.$footer;
            }
            echo $this->renderer->screen($title, $rows, $cursor, $message, [$footer],
                $editor ? 'No open reminders' : 'No matches',
                $editor ? $this->reminderLabels() : TaskShell::describe(...));
            $message = '';
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::QUIT, "\033"], true)) {
                return;
            }
            $edit = $editor && $key === KeyBindings::NOTES && $rows->isNotEmpty();
            $inspect = $key === KeyBindings::OPEN && $rows->isNotEmpty();
            if ($inspect || $edit || $key === KeyBindings::REFRESH || ($editor && $key === KeyBindings::AGENT)) {
                if ($inspect) {
                    $this->inspect($rows[$cursor]);
                } elseif ($edit) {
                    $message = $editor->edit($rows[$cursor]);
                } elseif ($key === KeyBindings::AGENT) {
                    $this->agent();
                }
                $selected = $rows->get($cursor);
                $rows = $load();
                $index = $selected ? $rows->search(fn ($row) => $row->is($selected)) : false;
                if ($index !== false) {
                    $cursor = $index;
                }
            }
            $cursor = $this->navigate($key, $cursor, $rows->count());
        }
    }

    // The first visible task always carries its date, even halfway through a group.
    private function reminderLabels(): Closure
    {
        $today = Task::today();
        $previous = null;

        return function (Task $task) use ($today, &$previous) {
            $date = $task->remind_on;
            $heading = match (true) {
                $date === $previous => '',
                $date < $today => 'Overdue · '.$date,
                $date === $today => 'Today',
                default => $date,
            };
            $previous = $date;

            return [$task->title.($task->project ? ' · '.$task->project->name : ''), $heading, $date <= $today];
        };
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
        $this->readLines('Keyboard shortcuts', $labels);
    }

    public function inspect(Task|Idea|TodoList $row): void
    {
        if (! $row instanceof Task || $row->isComplete()) {
            $this->readLines('Inspector', $this->renderer->wrap(self::details($row)));

            return;
        }

        $message = '';
        [$lines, $targets] = $this->taskLines($row);
        $cursor = array_key_first($targets) ?? 0;
        while (true) {
            $child = $targets[$cursor] ?? null;
            $footer = $child
                ? ($child->isComplete() ? 'x Reopen' : 'x Complete').'   e Rename   Enter Open   a Add subtask   j/k Select   q Back'
                : 'a Add subtask   j/k Scroll   Enter or q Back';
            echo $this->renderer->screen('Inspector', $lines, $cursor, $message, [$footer], '', fn ($line) => $line);
            $message = '';
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::QUIT, "\033"], true) || ($key === KeyBindings::OPEN && ! $child)) {
                return;
            }
            try {
                if ($key === KeyBindings::ADD) {
                    $name = $this->renderer->ask('New subtask');
                    if ($name === '') {
                        continue;
                    }
                    $child = $this->shell->addSubtask($row, $name);
                    $message = 'Added subtask · '.$name;
                } elseif ($child && $key === KeyBindings::COMPLETE) {
                    $this->shell->toggleSubtask($row, $child);
                } elseif ($child && $key === KeyBindings::RENAME) {
                    $name = $this->renderer->ask('New title');
                    if ($name === '') {
                        continue;
                    }
                    $this->shell->renameSubtask($row, $child, $name);
                } elseif ($child && $key === KeyBindings::OPEN) {
                    $this->inspect($child);
                } else {
                    $cursor = $this->navigate($key, $cursor, $lines->count());

                    continue;
                }
            } catch (ValidationException $error) {
                $message = $error->getMessage();

                continue;
            }
            $row->load('subtasks');
            [$lines, $targets] = $this->taskLines($row);
            $cursor = collect($targets)->search(fn (Task $target) => $target->is($child)) ?: 0;
        }
    }

    private function readLines(string $title, Collection $lines): void
    {
        $cursor = 0;
        while (true) {
            echo $this->renderer->screen($title, $lines, $cursor, '', ['j/k Scroll   Enter or q Back'], '', fn ($line) => $line);
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, [KeyBindings::OPEN, KeyBindings::QUIT, "\033", '?'], true)) {
                return;
            }
            $cursor = $this->navigate($key, $cursor, $lines->count());
        }
    }

    private function taskLines(Task $row): array
    {
        $lines = collect();
        $targets = [];
        foreach (self::parts($row) as $part) {
            if ($part instanceof Task) {
                foreach ($this->renderer->wrap(self::childLabel($part)) as $line) {
                    $targets[$lines->count()] = $part;
                    $lines->push($line);
                }
            } else {
                if ($lines->isNotEmpty()) {
                    $lines->push('');
                }
                $lines = $lines->concat($this->renderer->wrap($part));
            }
        }

        return [$lines, $targets];
    }

    private static function childLabel(Task $task): string
    {
        return ($task->isComplete() ? '[x] ' : '[ ] ').$task->title;
    }

    public static function details(Task|Idea|TodoList $row): string
    {
        $text = '';
        foreach (self::parts($row) as $part) {
            $text .= $part instanceof Task ? "\n".self::childLabel($part) : "\n\n".$part;
        }

        return ltrim($text);
    }

    private static function parts(Task|Idea|TodoList $row): array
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
                $parts[] = 'Subtasks · '.$children->filter->isComplete()->count().'/'.$children->count();
                array_push($parts, ...$children);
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

        return array_filter($parts, fn ($part) => $part !== null && $part !== '');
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
