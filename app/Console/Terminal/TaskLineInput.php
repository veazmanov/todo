<?php

namespace App\Console\Terminal;

use App\Models\TodoList;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Edits a single logical line. Enter commits it and opens the next line. */
final class TaskLineInput
{
    public function __construct(private Renderer $renderer, private Closure $readKey) {}

    public function editList(TaskBoard $board, TodoList $list, Collection $rows, int $cursor, string $key): ?int
    {
        $editing = in_array($key, KeyBindings::EDIT, true);
        $above = $key === 'O';
        $selected = $rows->get($cursor)?->id;
        do {
            $lines = $rows->map(fn ($task) => $task->title.($list->system_key && $task->project ? '  #'.$task->project->name : '').($task->maybe_on ? ' · Maybe' : ''));
            $index = $editing || $above || $rows->isEmpty() ? $cursor : $cursor + 1;
            if (! $list->system_key && ! $editing) {
                $index = $lines->count();
            }
            $lines->splice($index, $editing ? 1 : 0, ['']);
            $next = $this->line($lines, $index, $editing && $key !== 'cc' ? $rows[$cursor]->title : '', in_array($key, ['a', 'A'], true),
                function ($text) use ($board, $list, $rows, $cursor, $editing, $above, &$selected) {
                    if ($editing) {
                        if ($text !== $rows[$cursor]->title) {
                            $board->rename($rows[$cursor], $text);
                        }
                    } else {
                        $selected = $board->insert($list, $rows, $cursor, $above, $text)->id;
                    }
                }, $list->name);
            if (! $next) {
                break;
            }
            $rows = $board->rows($list);
            $cursor = $rows->search(fn ($row) => $row->id === $selected);
            $editing = $above = false;
        } while ($cursor !== false);

        return $selected;
    }

    public function line(Collection $lines, int $index, string $text, bool $append, callable $commit, string $heading = 'Inspector'): bool
    {
        $cursor = $append ? mb_strlen($text) : 0;
        $error = '';
        $screen = $this->renderer->screen($heading, $lines, $index, '', ['INSERT   Enter Next   Esc Finish   Ctrl+C Cancel'], '', fn ($line) => $line);
        echo $screen,"\033[?25h";
        $buffer = '';
        try {
            while (true) {
                $this->renderer->inputLine($text, $cursor, $error);
                $key = ($this->readKey)();
                if (in_array($key, [false, "\x03", "\x04"], true)) {
                    return false;
                }
                $error = '';
                if (in_array($key, ["\r", "\n", "\033"], true)) {
                    if (trim($text) === '') {
                        if ($key === "\033") {
                            return false;
                        }

                        continue;
                    }
                    try {
                        $commit(trim($text));

                        return $key !== "\033";
                    } catch (ValidationException $exception) {
                        $error = $exception->getMessage();

                        continue;
                    }
                }
                if (in_array($key, ["\033[D", "\x02"], true)) {
                    $cursor = max(0, $cursor - 1);
                } elseif (in_array($key, ["\033[C", "\x06"], true)) {
                    $cursor = min(mb_strlen($text), $cursor + 1);
                } elseif (in_array($key, ["\x01", "\033[H", "\033[1~"], true)) {
                    $cursor = 0;
                } elseif (in_array($key, ["\x05", "\033[F", "\033[4~"], true)) {
                    $cursor = mb_strlen($text);
                } elseif ($key === "\x15") {
                    $text = mb_substr($text, $cursor);
                    $cursor = 0;
                } elseif ($key === "\033[3~") {
                    $text = mb_substr($text, 0, $cursor).mb_substr($text, $cursor + 1);
                } elseif (in_array($key, ["\x7f", "\x08"], true) && $cursor > 0) {
                    $text = mb_substr($text, 0, $cursor - 1).mb_substr($text, $cursor);
                    $cursor--;
                } elseif (ord($key) >= 32 && $key !== "\x7f") {
                    $buffer .= $key;
                    if (! mb_check_encoding($buffer, 'UTF-8')) {
                        if (strlen($buffer) >= 4) {
                            $buffer = '';
                        }

                        continue;
                    }
                    $text = mb_substr($text, 0, $cursor).$buffer.mb_substr($text, $cursor);
                    $cursor += mb_strlen($buffer);
                    $buffer = '';
                }
            }
        } finally {
            echo "\033[?25l";
        }
    }
}
