<?php

namespace App\Console\Terminal;

use App\Actions\CreateTask;
use App\Enums\PlanningDestination;
use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class TaskShell
{
    private TaskBoard $board;

    public function __construct(private User $user)
    {
        $this->board = new TaskBoard($user);
    }

    public static function clean(string $value): string
    {
        return preg_replace('/\p{Cc}/u', ' ', $value) ?? '';
    }

    /** @return list<string> */
    public function run(array $args): array
    {
        $command = array_shift($args);
        if ($command === 'project') {
            $project = $this->board->createProject(implode(' ', $args));

            return ['Created '.$project->name];
        }
        if (str_starts_with((string) $command, '--')) {
            return [$this->add($args, $this->plan(substr($command, 2)))];
        }
        if ($command === 'add') {
            return [$this->add($args)];
        }
        if ($command === 'search' && trim(implode(' ', $args)) !== '') {
            return $this->search(trim(implode(' ', $args)))->map(self::describe(...))->all();
        }
        if (ctype_digit((string) $command) && $args === ['done']) {
            $task = $this->user->tasks()->find($command) ?? throw new InvalidArgumentException('Task not found.');
            $this->board->complete($task);

            return ["Completed #$task->id $task->title"];
        }
        if ($args !== []) {
            throw new InvalidArgumentException('Unexpected arguments. Try todo help.');
        }
        if ($command === 'help') {
            return ['todo opens the board. Press ? for shortcuts and Tab for more help.', 'todo [today|week|inbox|maybe|someday|projects|agent]', 'todo reminders (all)   todo scheduled (future)   todo due (today and overdue)', 'todo project "Name"   todo agent rename-projects', 'todo add "Title" [+Project] [@today|@week|@inbox|@maybe|@someday]', 'todo --maybe "Title" [+Project] (also --today, --week, --inbox, --someday)', 'todo search TEXT   todo ID done   todo agenda   todo morning'];
        }
        if ($command === 'projects') {
            return $this->board->rows(null)->map(self::describe(...))->all();
        }
        if (in_array($command, ['reminders', 'due', 'scheduled'], true)) {
            return $this->reminders($command)->map(self::describe(...))->all();
        }
        $plan = $this->plan($command);
        $list = $this->user->todoLists()->where('system_key', $plan->list()->value)->first();
        if (! $list) {
            return [];
        }

        return $this->board->rows($list)->filter(fn ($task) => $plan !== PlanningDestination::Maybe || $task->maybe_on)
            ->map(self::describe(...))->values()->all();
    }

    public function reminders(?string $filter = null): Collection
    {
        $query = $this->user->tasks()->whereNull('completed_at')->whereNotNull('remind_on');
        if (in_array($filter, ['due', 'scheduled'], true)) {
            $query->where('remind_on', $filter === 'due' ? '<=' : '>', Task::today());
        }

        return $query->with('project')->orderBy('remind_on')->orderBy('tasks.id')->get();
    }

    private function plan(string $name): PlanningDestination
    {
        return PlanningDestination::tryFrom($name === 'week' ? 'this-week' : $name)
            ?? throw new InvalidArgumentException('Unknown command or destination. Try todo help.');
    }

    private function add(array $args, ?PlanningDestination $plan = null): string
    {
        $words = [];
        $project = null;
        $literal = false;
        foreach ($args as $arg) {
            if (! $literal && $arg === '--') {
                $literal = true;
            } elseif (! $literal && str_starts_with($arg, '@')) {
                if ($plan) {
                    throw new InvalidArgumentException('Choose one destination.');
                }
                $plan = $this->plan(substr($arg, 1));
            } elseif (! $literal && str_starts_with($arg, '+')) {
                if ($project) {
                    throw new InvalidArgumentException('Choose one project.');
                }
                $project = $this->project(substr($arg, 1));
            } else {
                $words[] = $arg;
            }
        }

        return $this->capture(implode(' ', $words), $plan ?? PlanningDestination::Inbox, $project);
    }

    public function project(string $name): TodoList
    {
        $matches = $this->board->projects()->filter(fn ($p) => mb_strtolower($p->name) === mb_strtolower(trim($name)));
        if ($matches->count() !== 1) {
            throw new InvalidArgumentException('Expected one matching open project. Check todo projects.');
        }

        return $matches->sole();
    }

    public function editNotes(Task $task, Renderer $renderer): string
    {
        return (new NoteEditor($this->board, $renderer))->edit($task);
    }

    public function subtaskEdits(Task $parent): SubtaskEdits
    {
        return new SubtaskEdits($parent, $this->user, $this->board);
    }

    public function addSubtask(Task $parent, string $title): Task
    {
        return $this->board->addSubtask($parent, $title);
    }

    public function toggleSubtask(Task $parent, Task $child): void
    {
        $this->board->toggleSubtask($parent, $child);
    }

    public function renameSubtask(Task $parent, Task $child, string $title): void
    {
        $this->board->renameSubtask($parent, $child, $title);
    }

    public function reschedule(Task $task, string $date): void
    {
        $this->board->reschedule($task, $date);
    }

    public function capture(string $title, PlanningDestination $plan, ?TodoList $project = null, ?string $date = null): string
    {
        $fields = Validator::make(['title' => trim($title)], ['title' => 'required|string|max:255'])->validate();
        if ($project) {
            $project = $this->user->openProjects()->find($project->id) ?? throw new InvalidArgumentException('Project unavailable.');
        }
        if ($date !== null) {
            Validator::make(['date' => $date], ['date' => ['date_format:Y-m-d', 'after_or_equal:'.Task::today()]])->validate();
            if (! $this->user->email_verified_at) {
                throw new InvalidArgumentException('Verify your account email before scheduling a reminder.');
            }
            $fields += ['remind_on' => $date, 'email_reminder' => true];
        }
        $task = (new CreateTask)($this->board->planning($plan), $fields, project: $project, maybe: $plan === PlanningDestination::Maybe);

        return 'Added '.self::describe($task).' · '.$task->list->name;
    }

    public function reload(Task|Idea|TodoList $row): Task|Idea|TodoList
    {
        $query = match (true) {
            $row instanceof Task => $this->user->tasks(),
            $row instanceof Idea => $this->user->ideas(),
            default => $this->user->todoLists(),
        };

        return $query->findOrFail($row->id);
    }

    public function search(string $query): Collection
    {
        $matches = fn (array $parts) => mb_stripos(implode("\n", $parts), $query) !== false;
        $tasks = $this->user->tasks()->with(['list', 'project'])->latest('tasks.id')->get()
            ->filter(fn ($task) => $matches([$task->title, $task->project?->name, $task->blocked_reason,
                ...array_column($task->noteEntries(), 'body'), ...array_column($task->noteEntries(), 'title'), ...($task->tags ?? [])]));
        $projects = $this->user->todoLists()->projects()->get()->filter(fn ($p) => $matches([$p->name, $p->goal, ...array_column($p->note_entries ?? [], 'body')]));
        $ideas = new IdeaBoard($this->user);

        return $tasks->toBase()->concat($projects)->concat($ideas->rows(false, $query))->concat($ideas->rows(true, $query))->values();
    }

    public static function describe(Task|TodoList|Idea $row): string
    {
        if ($row instanceof TodoList) {
            return 'Project · '.$row->name.($row->finished_at ? ' [archived]' : '');
        }
        if ($row instanceof Idea) {
            return 'Idea · '.$row->title.($row->archived_at ? ' [archived]' : '');
        }

        return "$row->id  $row->title".($row->project ? '  #'.$row->project->name : '')
            .($row->maybe_on ? '  [if time permits]' : '').($row->blocked ? '  [blocked]' : '')
            .($row->remind_on ? '  [reminder '.$row->remind_on.']' : '').($row->isComplete() ? '  [done]' : '');
    }
}
