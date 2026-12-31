<?php

namespace App\Console\Terminal;

use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use Closure;
use Illuminate\Validation\ValidationException;

class TaskBrowser
{
    public function __construct(private Renderer $renderer, private Closure $readKey, private TaskShell $shell, private ?Closure $withRawInput = null, private PageHistory $history = new PageHistory) {}

    public function search(): void
    {
        $query = $this->renderer->ask('Search tasks, projects and ideas');
        if ($query === '') {
            return;
        }
        $this->history->branch();
        $this->results("Search · $query", fn () => $this->shell->search($query));
    }

    public function agent(): void
    {
        (new AgentSession)->run($this->shell, embedded: true);
    }

    public function reminders(NoteEditor $editor): void
    {
        $this->history->branch();
        $this->results('Reminders', $this->shell->reminders(...), $editor);
    }

    private function results(string $title, Closure $load, ?NoteEditor $editor = null, int $position = 0): void
    {
        $rows = $load();
        $cursor = min($position, max(0, $rows->count() - 1));
        $message = '';
        while (true) {
            $footer = $editor ? 'A AI   R Refresh' : 'R Refresh';
            if ($rows->isNotEmpty()) {
                $footer = ($editor ? 's Reschedule   n Notes   ' : '').'j/k Select   Enter Inspect   '.$footer;
            }
            echo $this->renderer->screen($title, $rows, $cursor, $message, ['? Help   q Back   '.$footer],
                $editor ? 'No open reminders' : 'No matches',
                $editor ? $this->reminderLabels() : TaskShell::describe(...));
            $message = '';
            $key = KeyBindings::normalize(($this->readKey)());
            if ($key === KeyBindings::BACK) {
                $this->history->remember(fn () => $this->results($title, $load, $editor, $cursor));

                return;
            }
            if ($key === KeyBindings::FORWARD && $this->history->reopen()) {
                $key = KeyBindings::REFRESH;
            }
            if (in_array($key, [KeyBindings::QUIT, "\033"], true)) {
                $this->history->branch();

                return;
            }
            if ($key === '?') {
                $this->help([], $editor ? 'Reminders' : 'Search');

                continue;
            }
            if ($editor && $key === KeyBindings::SCHEDULE && $rows->isNotEmpty()) {
                $task = $rows[$cursor];
                $date = $this->renderer->ask('Reminder · YYYY-MM-DD or t for tomorrow');
                if ($date === '') {
                    $message = 'Reschedule cancelled.';

                    continue;
                }
                if ($date === 't') {
                    $date = now(Task::TIMEZONE)->addDay()->toDateString();
                }
                try {
                    $this->shell->reschedule($task, $date);
                    $message = "Reminder moved to $date";
                } catch (ValidationException $error) {
                    $message = $error->validator->errors()->first();

                    continue;
                } catch (\App\Exceptions\TaskChangedException|\App\Exceptions\TaskUnavailableException $error) {
                    $message = $error->getMessage();
                }
                $key = KeyBindings::REFRESH;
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
            $cursor = max(0, min($cursor + (KeyBindings::STEPS[$key] ?? 0), $rows->count() - 1));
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

            return [$task->title, $heading, $date <= $today, $task->project?->name];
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

    public function help(array $commands, string $start = 'This view'): void
    {
        $pages = ShortcutGuide::pages($commands);
        if ($start === 'Inspector') {
            $pages = ['Inspector' => $commands] + $pages;
            unset($pages['This view']);
        } elseif (! $commands) {
            unset($pages['This view']);
        }
        $names = array_keys($pages);
        $page = array_search($start, $names, true);
        $cursor = 0;
        while (true) {
            $name = $names[$page];
            $text = collect($pages[$name])->map(fn ($label, $key) => $key.str_repeat(' ', max(2, 11 - mb_strwidth($key))).$label)->implode("\n");
            $lines = $this->renderer->wrap($text);
            $heading = $name.' · '.($page + 1).'/'.count($pages);
            echo $this->renderer->screen($heading, $lines, $cursor, '',
                ['Tab Next   q Back   j/k Scroll   [ ] Previous / next'], '', fn ($line) => $line);
            $key = KeyBindings::normalize(($this->readKey)());
            if (in_array($key, ['q', '?', KeyBindings::BACK, KeyBindings::OPEN, "\033"], true)) {
                return;
            }
            if (in_array($key, [KeyBindings::FORWARD, ']', '[', "\033[C", "\033[D", "\033[Z"], true)) {
                $step = in_array($key, ['[', "\033[D", "\033[Z"], true) ? -1 : 1;
                $page = ($page + $step + count($pages)) % count($pages);
                $cursor = 0;
            } else {
                $cursor = $this->navigate($key, $cursor, $lines->count());
            }
        }
    }

    public function inspect(Task|Idea|TodoList $row): void
    {
        $this->history->branch();
        $this->openInspector($row);
    }

    private function openInspector(Task|Idea|TodoList $row, ?int $position = null): void
    {
        if (! $row instanceof Task || $row->isComplete()) {
            $this->readLines($row, $position ?? 0);

            return;
        }

        $edits = $this->shell->subtaskEdits($row);
        $message = '';
        [$lines, $targets] = $this->taskLines($row);
        $cursor = min($position ?? array_key_first($targets) ?? 0, max(0, $lines->count() - 1));
        while (true) {
            $child = $targets[$cursor] ?? null;
            $footer = $child
                ? ($child->isComplete() ? 'x Reopen' : 'x Complete').'   i/A Edit   Enter Open   u Undo'
                : 'o Add subtask   j/k Scroll   q Back';
            echo $this->renderer->screen('Inspector', $lines, $cursor, $message,
                ['NORMAL   o/O Insert   n Notes   ? Help   q Back', $footer], '', fn ($line) => $line);
            $message = '';
            $key = KeyBindings::normalize(($this->readKey)());
            if ($key === KeyBindings::BACK) {
                $this->rememberInspector($row, $cursor);

                return;
            }
            if (in_array($key, [KeyBindings::QUIT, "\033"], true) || ($key === KeyBindings::OPEN && ! $child)) {
                $this->history->branch();

                return;
            }
            $selected = $child?->id;
            try {
                if ($key === KeyBindings::FORWARD && $this->history->reopen()) {
                    $row->load('subtasks');
                } elseif ($key === KeyBindings::NOTES) {
                    $message = $this->shell->editNotes($row, $this->renderer);
                    $row->refresh();
                } elseif ($key === '?') {
                    $this->help([], 'Subtasks');

                    continue;
                } elseif (in_array($key, ['o', 'O'], true) || ($child && in_array($key, ['i', 'A'], true))) {
                    $edit = fn (Closure $read) => $this->insertMode($row, $child, $key, $edits, $read);
                    $selected = $this->withRawInput ? ($this->withRawInput)($edit) : $edit($this->readKey);
                } elseif ($key === 'u') {
                    $id = $edits->undo();
                    if ($id === null) {
                        $message = 'Nothing to undo.';

                        continue;
                    }
                    $selected = $id;
                    $message = 'Undone.';
                } elseif ($child && $key === KeyBindings::COMPLETE) {
                    $edits->toggle($child);
                } elseif ($child && $key === KeyBindings::RENAME) {
                    $name = $this->renderer->ask('New title');
                    if ($name === '') {
                        continue;
                    }
                    $edits->rename($child, $name);
                } elseif ($child && isset(KeyBindings::REORDER[$key])) {
                    $edits->move($child, KeyBindings::REORDER[$key]);
                } elseif ($child && $key === 'd') {
                    if (! $this->renderer->confirmDismissKey($this->readKey)) {
                        continue;
                    }
                    $nested = $child->subtasks()->exists();
                    if ($nested && $this->renderer->ask('Dismiss subtask and all its children?', 'y confirms') !== 'y') {
                        continue;
                    }
                    $edits->dismiss($child, $nested);
                    $message = 'Dismissed · u to undo';
                } elseif ($child && $key === KeyBindings::OPEN) {
                    $this->inspect($child);
                    $row->load('subtasks');
                } else {
                    $cursor = $this->navigate($key, $cursor, $lines->count());

                    continue;
                }
            } catch (ValidationException $error) {
                $message = $error->getMessage();

                continue;
            }
            [$lines, $targets] = $this->taskLines($row);
            $index = collect($targets)->search(fn (Task $target) => $target->id === $selected);
            $cursor = $index === false ? min($cursor, array_key_last($targets) ?? 0) : $index;
        }
    }

    private function insertMode(Task $parent, ?Task $child, string $key, SubtaskEdits $edits, Closure $read): ?int
    {
        $input = new TaskLineInput($this->renderer, $read);
        $editing = in_array($key, ['i', 'A'], true);
        $above = $key === 'O';
        do {
            [$lines,$targets] = $this->taskLines($parent);
            $indexes = $child ? array_keys(array_filter($targets, fn ($task) => $task->is($child))) : array_keys($targets);
            if ($editing) {
                $index = $indexes[0];
                $lines->splice($index, count($indexes), ['']);
            } else {
                $index = $indexes ? ($above ? $indexes[0] : end($indexes) + 1) : $lines->count();
                $lines->splice($index, 0, ['']);
            }
            $next = $input->line($lines, $index, $editing ? $child->title : '', $key === 'A',
                function ($text) use ($edits, &$child, $editing, $above, $parent) {
                    if ($editing) {
                        if ($text !== $child->title) {
                            $edits->rename($child, $text);
                        }
                    } else {
                        $child = $edits->insert($text, $child, $above);
                    }
                    $child = $parent->subtasks->find($child->id);
                });
            $editing = $above = false;
        } while ($next);

        return $child?->id;
    }

    private function rememberInspector(Task|Idea|TodoList $row, int $cursor): void
    {
        $this->history->remember(fn () => $this->openInspector($this->shell->reload($row), $cursor));
    }

    private function readLines(Task|Idea|TodoList $row, int $cursor): void
    {
        $title = 'Inspector';
        $lines = $this->renderer->wrap(self::details($row));
        $cursor = min($cursor, max(0, $lines->count() - 1));
        while (true) {
            echo $this->renderer->screen($title, $lines, $cursor, '', ['? Help   j/k Scroll   Enter or q Back'], '', fn ($line) => $line);
            $key = KeyBindings::normalize(($this->readKey)());
            if ($key === '?') {
                $this->help(['j/k' => 'Scroll read-only details', 'Enter' => 'Back', 'q' => 'Back'], 'Inspector');

                continue;
            }
            if ($key === KeyBindings::BACK) {
                $this->rememberInspector($row, $cursor);

                return;
            }
            if (in_array($key, [KeyBindings::OPEN, KeyBindings::QUIT, "\033"], true)) {
                return;
            }
            $cursor = $this->navigate($key, $cursor, $lines->count());
        }
    }

    private function taskLines(Task $row): array
    {
        $lines = collect();
        $targets = [];
        $width = $this->renderer->wrapWidth();
        foreach (self::parts($row) as $part) {
            if ($part instanceof Task) {
                foreach ($this->renderer->wrap(self::childLabel($part), $width) as $line) {
                    $targets[$lines->count()] = $part;
                    $lines->push($line);
                }
            } else {
                if ($lines->isNotEmpty()) {
                    $lines->push('');
                }
                $lines = $lines->concat($this->renderer->wrap($part, $width));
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
            $parts[] = ! $row->isComplete() && $row->remind_on && $row->remind_on > Task::today()
                ? 'Appears in '.$row->list->name.' on '.(new \DateTimeImmutable($row->remind_on))->format('D j M Y')
                : 'List · '.$row->list->name;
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
            $labels = $matches->map(fn ($name, $key) => ($key === KeyBindings::GLOBAL_SEARCH ? (isset($actions['/']) ? ':' : '/') : $key).'   '.$name)->values();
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
