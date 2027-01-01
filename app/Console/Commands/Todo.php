<?php

namespace App\Console\Commands;

use App\Console\Terminal\AgentSession;
use App\Console\Terminal\IdeaBoard;
use App\Console\Terminal\IdeaScreen;
use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\NoteEditor;
use App\Console\Terminal\PageHistory;
use App\Console\Terminal\ProjectPicker;
use App\Console\Terminal\ProjectRenamer;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskLineInput;
use App\Console\Terminal\TaskShell;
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
use Symfony\Component\Console\Output\OutputInterface;

class Todo extends Command
{
    protected $signature = 'todo {args?*}';

    protected $description = 'Browse and edit tasks in an interactive terminal';

    private Terminal $terminal;

    public function handle(): int
    {
        if (! ($user = User::forTerminal())) {
            $this->error('Set TODO_SSH_LOGIN and TODO_USER_ID for this login.');

            return self::FAILURE;
        }
        auth()->setUser($user);
        $args = $this->argument('args');
        $shell = new TaskShell($user);
        $rename = $args === ['agent', 'rename-projects'] || $args === ['rename-projects'];
        if (! $rename && $args !== [] && $args !== ['open'] && $args !== ['agent']) {
            try {
                if ($args === ['pipe']) {
                    $args = explode("\0", rtrim(stream_get_contents(STDIN), "\0"));
                }
                foreach ($shell->run($args) as $line) {
                    $this->output->writeln(TaskShell::clean($line), OutputInterface::OUTPUT_RAW);
                }

                return self::SUCCESS;
            } catch (\InvalidArgumentException|ValidationException|TaskUnavailableException|TaskChangedException $error) {
                fwrite(STDERR, TaskShell::clean($error->getMessage())."\n");

                return self::FAILURE;
            }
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

        if ($args === ['agent']) {
            (new AgentSession)->run($shell);

            return self::SUCCESS;
        }
        $this->terminal = new Terminal;
        echo "\033[?1049h";
        try {
            if ($rename) {
                return (new ProjectRenamer($user))->review(new Renderer($this->terminal), $this->key(...));
            }
            $this->browse(new TaskBoard($user), new IdeaBoard($user), $shell);
        } finally {
            $this->terminal->restoreTty();
            echo "\033[?25h\033[?1049l";
        }

        return self::SUCCESS;
    }

    private function browse(TaskBoard $board, IdeaBoard $ideas, TaskShell $shell): void
    {
        $renderer = new Renderer($this->terminal);
        $editor = new NoteEditor($board, $renderer);
        $history = new PageHistory;
        $browser = new TaskBrowser($renderer, $this->key(...), $shell, $this->withRawInput(...), $history);
        $picker = new ProjectPicker($renderer, $this->key(...), $board);
        $ideaScreen = null;
        $archive = false;
        $message = '';
        $list = $board->planning(PlanningDestination::Today);
        $cursor = 0;
        while (true) {
            $reading = true;
            try {
                $rows = $ideaScreen?->rows() ?? $board->rows($list, $archive);
                $reading = false;
                if (isset($selected)) {
                    $index = $rows->search(fn ($row) => $row->id === $selected);
                    $cursor = $index === false ? $cursor : $index;
                    unset($selected);
                }
                while (true) {
                    $cursor = max(0, min($cursor, $rows->count() - 1));
                    echo $ideaScreen?->render($rows, $cursor, $message) ?? $renderer->render($list, $rows, $cursor, $message, $archive);
                    $message = '';
                    $key = KeyBindings::read($this->key(...));
                    $row = $rows->get($cursor);
                    if ($key === '?' || $key === KeyBindings::PALETTE) {
                        $commands = KeyBindings::commands(
                            ideas: $ideaScreen !== null,
                            projects: ! $ideaScreen && ! $list,
                            selected: $row !== null,
                            archive: $ideaScreen?->archived() ?? $archive,
                            linked: (bool) $row?->project_id,
                            planning: (bool) $list?->system_key,
                        );
                        if ($key === '?') {
                            $browser->help($commands);

                            continue;
                        }
                        $key = $browser->palette($commands);
                        if ($key === null) {
                            continue;
                        }
                    }
                    $page = [$list, $archive, $ideaScreen, $cursor, $row?->id];
                    if ($key === KeyBindings::BACK || $key === KeyBindings::FORWARD) {
                        if ($key === KeyBindings::FORWARD && $history->reopen()) {
                            $selected = $row?->id;
                            break;
                        }
                        $target = $key === KeyBindings::BACK ? $history->back($page) : $history->forward($page);
                        if (! $target) {
                            $message = $key === KeyBindings::BACK ? 'No earlier page.' : 'No later page.';

                            continue;
                        }
                        [$list, $archive, $ideaScreen, $cursor, $selected] = $target;
                        break;
                    }
                    if (in_array($key, [KeyBindings::AGENT, KeyBindings::REMINDERS, KeyBindings::REFRESH], true)) {
                        if ($key === KeyBindings::AGENT) {
                            $browser->agent();
                        } elseif ($key === KeyBindings::REMINDERS) {
                            $browser->reminders($editor);
                        }
                        $selected = $row?->id;

                        break;
                    }
                    if ($key === KeyBindings::SCHEDULE && $row instanceof Task) {
                        $key = $browser->schedule($row);
                        if ($key === null) {
                            continue;
                        }
                    }
                    if ($key === KeyBindings::GLOBAL_SEARCH || ($key === KeyBindings::SEARCH && ! $ideaScreen)) {
                        $browser->search();
                        $selected = $row?->id;

                        break;
                    }
                    if ($key === KeyBindings::OPEN && $row instanceof Task) {
                        $browser->inspect($row);
                        $selected = $row->id;

                        break;
                    }
                    if ($key === KeyBindings::QUIT) {
                        return;
                    }
                    if (KeyBindings::moves($key)) {
                        $cursor = KeyBindings::move($key, $cursor, $rows->count());

                        continue;
                    }
                    $editLine = $list && ($key === 'O' || ($row && in_array($key, KeyBindings::EDIT, true)));
                    if (($list && $key === KeyBindings::INSERT) || $editLine) {
                        $selected = $this->withRawInput(fn ($read) => (new TaskLineInput($renderer, $read))->editList($board, $list, $rows, $cursor, $key));
                        break;
                    }
                    if ($key === KeyBindings::GO) {
                        $project = $picker->go();
                        if (! $project) {
                            continue;
                        }
                        $archive = false;
                        $list = $project;
                        $ideaScreen = null;
                        $cursor = 0;
                    } elseif (isset(KeyBindings::VIEWS[$key])) {
                        $archive = false;
                        $view = KeyBindings::VIEWS[$key];
                        $ideaScreen = $view === 'ideas' ? new IdeaScreen($ideas, $renderer, $editor, $picker) : null;
                        $list = $view instanceof PlanningDestination ? $board->planning($view) : null;
                        $cursor = 0;
                    } elseif ($ideaScreen) {
                        if (in_array($key, [KeyBindings::ARCHIVES, KeyBindings::SEARCH], true)) {
                            $ideaScreen = clone $ideaScreen;
                        }
                        $message = $ideaScreen->handle($key, $row, $cursor);
                    } elseif (! $list && $key === KeyBindings::ARCHIVES) {
                        $archive = ! $archive;
                        $cursor = 0;
                    } elseif ($row instanceof TodoList && $key === KeyBindings::ARCHIVE) {
                        $board->toggleArchive($row);
                        $message = ($archive ? 'Restored ' : 'Archived ').$row->name;
                    } elseif ($archive && $row instanceof TodoList && $key === KeyBindings::OPEN) {
                        $browser->inspect($row);
                    } elseif ($archive) {
                        continue;
                    } elseif ($key === KeyBindings::UNDO) {
                        $restored = $board->undo();
                        $message = $restored ? 'Undone · '.$restored->title : 'Nothing to undo.';
                        if ($restored && $list) {
                            $selected = $restored->id;
                        }
                    } elseif ($row instanceof TodoList && $key === KeyBindings::OPEN) {
                        $list = $row;
                        $cursor = 0;
                    } elseif (! $list && $key === KeyBindings::ADD) {
                        if (($name = $renderer->ask('New project')) !== '') {
                            $list = $board->createProject($name);
                            $cursor = 0;
                            $message = 'Created '.$list->name;
                        }
                    } elseif ($row instanceof Task && $list?->system_key && isset(KeyBindings::REORDER[$key])) {
                        $selected = $row->id;
                        $board->reorder($list, $rows, $cursor, KeyBindings::REORDER[$key]);
                    } elseif ($row instanceof Task && $key === KeyBindings::COPY) {
                        $board->yank($row);
                        $message = 'Copied '.$row->title.' · p to paste';

                        continue;
                    } elseif ($list && in_array($key, [KeyBindings::PUT, KeyBindings::PUT_ABOVE], true)) {
                        $pasted = $board->put($list, $rows, $cursor, above: $key === KeyBindings::PUT_ABOVE);
                        if (! $pasted) {
                            $message = 'Nothing copied yet. Press yy on a task first.';

                            continue;
                        }
                        $selected = $pasted->id;
                        $message = 'Pasted '.$pasted->title.' · u to undo';
                    } elseif ($row instanceof Task && $key === KeyBindings::LINK) {
                        $message = $picker->choose($row, $board->projects(), $board->link(...));
                        $selected = $row->id;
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
                    } elseif ($row instanceof Task && $key === KeyBindings::NOTES) {
                        $message = $editor->edit($row);
                    } else {
                        continue;
                    }
                    [$oldList, $oldArchive, $oldIdeas] = $page;
                    if ($list?->id !== $oldList?->id || $archive !== $oldArchive
                        || $ideaScreen?->archived() !== $oldIdeas?->archived()
                        || $ideaScreen?->filter() !== $oldIdeas?->filter()) {
                        $history->visit($page);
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

    private ?string $pendingKey = null;

    private function key(): string|false
    {
        return $this->withRawInput(fn ($read) => $read());
    }

    private function withRawInput(callable $run): mixed
    {
        $this->terminal->setTty('-icanon -echo -isig -ixon -iexten min 1 time 0');
        try {
            return $run($this->readKey(...));
        } finally {
            $this->terminal->restoreTty();
        }
    }

    private function readKey(): string|false
    {
        $key = $this->pendingKey ?? fgetc(STDIN);
        $this->pendingKey = null;
        if ($key !== "\033") {
            return $key;
        }

        // Consume arrows as a unit, but preserve a command typed just after Escape.
        $sequence = $key;
        $write = $except = null;
        while (strlen($sequence) < 32) {
            $read = [STDIN];
            if (! stream_select($read, $write, $except, 0, 30000) || ($next = fgetc(STDIN)) === false) {
                break;
            }
            if (strlen($sequence) === 1 && ! in_array($next, ['[', 'O'], true)) {
                $this->pendingKey = $next;
                break;
            }
            $sequence .= $next;
            if (strlen($sequence) > 2 && ord($next) >= 64) {
                break;
            }
        }

        return $sequence;
    }
}
