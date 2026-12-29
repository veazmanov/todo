<?php

namespace App\Console\Commands;

use App\Console\TaskBoard;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Laravel\Prompts\Terminal;
use RuntimeException;

class Todo extends Command
{
    private const MOVES = ['m' => 'maybe', 's' => 'someday', 'w' => 'this-week', 'T' => 'today', 'I' => 'inbox'];

    protected $signature = 'todo';

    protected $description = 'Browse and edit tasks in an interactive terminal';

    private Terminal $terminal;

    private string $message = '';

    public function handle(): int
    {
        $login = posix_getpwuid(posix_geteuid())['name'];
        if (! $login || $login !== config('todo.login') || ! ($user = User::find(config('todo.user_id')))) {
            $this->error('Set TODO_SSH_LOGIN and TODO_USER_ID for this login.');

            return self::FAILURE;
        }
        if (! stream_isatty(STDIN) || ! stream_isatty(STDOUT) || ! $this->input->isInteractive()) {
            $this->error('An interactive terminal is required. Use ssh -t.');

            return self::FAILURE;
        }

        $path = $user->getConnection()->getDatabaseName();
        if ($user->getConnection()->getDriverName() === 'sqlite' && (! is_writable($path) || ! is_writable(dirname($path)))) {
            $this->error('SQLite needs write access to its file and directory. Check your groups and reconnect SSH.');

            return self::FAILURE;
        }

        auth()->setUser($user);
        $this->terminal = new Terminal;
        echo "\033[?1049h";
        try {
            $this->browse(new TaskBoard($user));
        } finally {
            $this->terminal->restoreTty();
            echo "\033[?25h\033[?1049l";
        }

        return self::SUCCESS;
    }

    private function browse(TaskBoard $board): void
    {
        $list = $board->planning('today');
        $cursor = 0;
        while (true) {
            $reading = true;
            try {
                $rows = $board->rows($list);
                $reading = false;
                if (isset($selected)) {
                    $index = $rows->search(fn ($row) => $row->id === $selected);
                    $cursor = $index === false ? $cursor : $index;
                    unset($selected);
                }
                while (true) {
                    $cursor = max(0, min($cursor, $rows->count() - 1));
                    $this->draw($list, $rows, $cursor);
                    $key = $this->key();
                    $row = $rows->get($cursor);
                    if (in_array($key, ['q', "\x03", "\x04", false], true)) {
                        return;
                    }
                    if ($key === 'j' || $key === 'k') {
                        $cursor += $key === 'j' ? 1 : -1;

                        continue;
                    }
                    if (in_array($key, ['t', 'i', 'p', 'W', 'S'], true)) {
                        $list = match ($key) {
                            't' => $board->planning('today'),
                            'i' => $board->planning('inbox'),
                            'p' => null,
                            'W' => $board->planning('this-week'),
                            'S' => $board->planning('someday'),
                        };
                        $cursor = 0;
                    } elseif ($row instanceof TodoList && in_array($key, ["\r", "\n"], true)) {
                        $list = $row;
                        $cursor = 0;
                    } elseif ($list && $key === 'a') {
                        if (($title = $this->askTitle('New task')) !== '') {
                            $board->add($list, $title);
                            $this->message = 'Added '.$title;
                        }
                    } elseif ($row instanceof Task && isset(self::MOVES[$key])) {
                        $target = $board->move($row, self::MOVES[$key]);
                        $this->message = "Moved to $target · $row->title";
                        $selected = $row->id;
                    } elseif ($row instanceof Task && $key === 'x') {
                        $board->complete($row);
                        $this->message = 'Completed '.$row->title;
                    } elseif ($row instanceof Task && $key === 'e') {
                        if (($title = $this->askTitle('New title')) !== '') {
                            $board->rename($row, $title);
                        }
                    } elseif ($row instanceof Task && $key === 'n') {
                        $this->editNote($board, $row);
                    } elseif ($key !== 'r') {
                        continue;
                    }
                    break;
                }
            } catch (ModelNotFoundException) {
                $this->message = 'Task or project no longer available.';
                $list = null;
            } catch (ValidationException $error) {
                $this->message = $error->getMessage();
            } catch (RuntimeException $error) {
                if ($reading) {
                    throw $error;
                }
                $this->message = 'Could not save. Check for changes and try again.';
            }
        }
    }

    private function key(): string|false
    {
        $this->terminal->setTty('-icanon -echo -isig -ixon min 1 time 0');
        try {
            return fgetc(STDIN);
        } finally {
            $this->terminal->restoreTty();
        }
    }

    private function draw(?TodoList $list, Collection $rows, int $cursor): void
    {
        $this->terminal->initDimensions();
        $height = max(1, $this->terminal->lines() - 7);
        $start = max(0, $cursor - $height + 1);
        $title = $list?->name ?? 'Projects';
        $position = $rows->isEmpty() ? 0 : $cursor + 1;
        $lines = [
            "\033[1;36m".$this->clean(" TODO   /   $title    $position/{$rows->count()}")."\033[0m",
            $this->clean(' t Today  i Inbox  p Projects  W This Week  S Someday  r Refresh  q Quit'),
            '',
        ];
        foreach ($rows->slice($start, $height) as $i => $row) {
            if ($row instanceof TodoList) {
                $label = "$row->name  ($row->open_project_tasks_count)";
            } else {
                $context = $list->system_key ? $row->project?->name : $list->urgency($row);
                $label = ($row->blocked ? '[blocked] ' : '').($row->maybe_on ? '[maybe] ' : '').$row->title;
                $label .= $row->subtasks_count ? "  $row->done_count/$row->subtasks_count" : '';
                $label .= $context ? "   · $context" : '';
            }
            $lines[] = $i === $cursor ? "\033[7m".$this->clean(' > '.$label.' ')."\033[0m" : $this->clean('   '.$label);
        }
        if ($rows->isEmpty()) {
            $lines[] = $list ? ' No open tasks' : ' No open projects';
        }
        $lines[] = '';
        $lines[] = $this->clean($list ? ' j/k Select   a Add   e Rename   n Notes (Vim)   x Complete' : ' j/k Select   Enter Open project');
        if ($list) {
            $inbox = $rows->get($cursor)?->project_id ? 'Not planned' : 'Inbox';
            $lines[] = $this->clean(" Move   m Maybe  s Someday  w This Week  T Today  I $inbox");
        }
        $lines[] = $this->clean(' '.$this->message);
        $this->message = '';
        echo "\033[?25l\033[H\033[2J", implode("\n", $lines);
    }

    private function clean(string $value): string
    {
        return mb_strimwidth(preg_replace('/\p{Cc}/u', ' ', $value) ?? '', 0, max(2, $this->terminal->cols() - 1), '…');
    }

    private function askTitle(string $label): string
    {
        echo "\033[?25h\r\033[K", $label, ' (blank cancels): ';

        return trim((string) fgets(STDIN));
    }

    private function editNote(TaskBoard $board, Task $task): void
    {
        $entries = $task->noteEntries();
        $index = 0;
        if (count($entries) > 1) {
            echo "\033[H\033[2J";
            foreach ($entries as $i => $entry) {
                echo $this->clean(($i + 1).'  '.$entry['title']), "\n";
            }
            $index = (int) $this->askTitle('Note number') - 1;
            if (! isset($entries[$index])) {
                return;
            }
        }

        $original = $entries[$index]['body'] ?? '';
        $file = tempnam(sys_get_temp_dir(), 'todo-');
        if (! $file || file_put_contents($file, $original) === false) {
            throw new RuntimeException('Cannot prepare note.');
        }
        try {
            echo "\033[?25h";
            $vim = proc_open(['vim', '-N', '-u', 'NONE', '-i', 'NONE', '-n', '--', $file], [STDIN, STDOUT, STDERR], $pipes);
            if (! $vim || proc_close($vim) !== 0) {
                $this->message = 'Edit cancelled.';

                return;
            }
            $body = file_get_contents($file);
            if ($body !== false && $body !== $original) {
                try {
                    $board->saveNote($task, $index, preg_replace('/\n$/', '', $body));
                } catch (RuntimeException|ValidationException $error) {
                    $this->message = 'Unsaved draft: '.$file;
                    $file = null;

                    return;
                }
                $this->message = 'Note saved.';
            }
        } finally {
            if ($file !== null) {
                unlink($file);
            }
        }
    }
}
