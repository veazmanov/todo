<?php

namespace App\Console\Commands;

use App\Console\Terminal\IdeaBoard;
use App\Console\Terminal\IdeaScreen;
use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\NoteEditor;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Enums\PlanningDestination;
use App\Exceptions\InvalidTaskMoveException;
use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Laravel\Prompts\Terminal;
use RuntimeException;

class Todo extends Command
{
    protected $signature = 'todo';

    protected $description = 'Browse and edit tasks in an interactive terminal';

    private Terminal $terminal;

    public function handle(): int
    {
        if (! ($user = User::forTerminal())) {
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
            $this->browse(new TaskBoard($user), new IdeaBoard($user));
        } finally {
            $this->terminal->restoreTty();
            echo "\033[?25h\033[?1049l";
        }

        return self::SUCCESS;
    }

    private function browse(TaskBoard $board, IdeaBoard $ideas): void
    {
        $renderer = new Renderer($this->terminal);
        $editor = new NoteEditor($board, $renderer);
        $ideaScreen = null;
        $message = '';
        $list = $board->planning(PlanningDestination::Today);
        $cursor = 0;
        while (true) {
            $reading = true;
            try {
                $rows = $ideaScreen?->rows() ?? $board->rows($list);
                $reading = false;
                if (isset($selected)) {
                    $index = $rows->search(fn ($row) => $row->id === $selected);
                    $cursor = $index === false ? $cursor : $index;
                    unset($selected);
                }
                while (true) {
                    $cursor = max(0, min($cursor, $rows->count() - 1));
                    echo $ideaScreen?->render($rows, $cursor, $message) ?? $renderer->render($list, $rows, $cursor, $message);
                    $message = '';
                    $key = $this->key();
                    $row = $rows->get($cursor);
                    if ($key === KeyBindings::QUIT) {
                        return;
                    }
                    if ($key === KeyBindings::NEXT || $key === KeyBindings::PREVIOUS) {
                        $cursor += $key === KeyBindings::NEXT ? 1 : -1;

                        continue;
                    }
                    if (isset(KeyBindings::VIEWS[$key])) {
                        $view = KeyBindings::VIEWS[$key];
                        $ideaScreen = $view === 'ideas' ? new IdeaScreen($ideas, $renderer, $editor, $this->key(...)) : null;
                        $list = $view instanceof PlanningDestination ? $board->planning($view) : null;
                        $cursor = 0;
                    } elseif ($ideaScreen) {
                        $message = $ideaScreen->handle($key, $row, $cursor);
                    } elseif ($key === KeyBindings::UNDO) {
                        $restored = $board->undo();
                        $message = $restored ? 'Restored '.$restored->title : 'Nothing to undo.';
                        if ($restored && $list) {
                            $selected = $restored->id;
                        }
                    } elseif ($row instanceof TodoList && $key === KeyBindings::OPEN) {
                        $list = $row;
                        $cursor = 0;
                    } elseif ($list && $key === KeyBindings::ADD) {
                        if (($title = $renderer->ask('New task')) !== '') {
                            $board->add($list, $title);
                            $message = 'Added '.$title;
                        }
                    } elseif ($row instanceof Task && isset(KeyBindings::MOVES[$key])) {
                        $target = $board->move($row, KeyBindings::MOVES[$key]);
                        $message = "Moved to $target · $row->title";
                        $selected = $row->id;
                    } elseif ($row instanceof Task && $key === KeyBindings::DISMISS) {
                        if ($row->subtasks_exists && $renderer->ask('Dismiss task and all subtasks?', 'y confirms') !== 'y') {
                            $message = 'Dismissal cancelled.';

                            continue;
                        }
                        $board->dismiss($row, confirmed: (bool) $row->subtasks_exists);
                        $message = 'Dismissed '.$row->title;
                    } elseif ($row instanceof Task && $key === KeyBindings::COMPLETE) {
                        $board->complete($row);
                        $message = 'Completed '.$row->title;
                    } elseif ($row instanceof Task && $key === KeyBindings::RENAME) {
                        if (($title = $renderer->ask('New title')) !== '') {
                            $board->rename($row, $title);
                        }
                    } elseif ($row instanceof Task && $key === KeyBindings::NOTES) {
                        $message = $editor->edit($row);
                    } elseif ($key !== KeyBindings::REFRESH) {
                        continue;
                    }
                    break;
                }
            } catch (TaskChangedException|TaskUnavailableException|InvalidTaskMoveException $error) {
                $message = $error->getMessage();
            } catch (ModelNotFoundException) {
                $message = $ideaScreen ? 'Idea no longer available.' : 'Task or project no longer available.';
                $list = null;
            } catch (ValidationException $error) {
                $message = $error->getMessage();
            } catch (RuntimeException $error) {
                if ($reading) {
                    throw $error;
                }
                $message = 'Could not save. Check for changes and try again.';
            }
        }
    }

    private function key(): string
    {
        $this->terminal->setTty('-icanon -echo -isig -ixon min 1 time 0');
        try {
            return KeyBindings::normalize(fgetc(STDIN));
        } finally {
            $this->terminal->restoreTty();
        }
    }
}
