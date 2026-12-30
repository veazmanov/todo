<?php

namespace App\Console\Terminal;

use App\Models\Task;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class TaskAgent
{
    private const INSTRUCTIONS = <<<'PROMPT'
Interpret one request for a personal task manager. Return only a JSON object with these fields:
action: "reschedule", "remind", "add", "search", "list", or "clarify".
text: the task title without the command or scheduling phrase, literal search phrase, or a short clarification question.
plan: "inbox", "today", "this-week", "someday", "maybe". Default inbox. Use today for reminders.
project: explicit project name only, otherwise null.
days: integer number of calendar days from today for relative reminders (tomorrow=1, a week=7), otherwise null.
date: YYYY-MM-DD for an absolute reminder, otherwise null.
Use reschedule for changes or corrections to existing reminders. Never create a new reminder for an edit.
For reschedule, text must be the explicit #ID or a short distinctive literal keyword from the title, e.g. "Ryanair". The app looks it up. Do not invent IDs.
For reschedule with an unclear or incomplete target date, leave days and date null so the app can ask for the exact date. Example: "my ryanair flight check in reminder should be in Jan not March" means reschedule, text "ryanair", days null, date null. Never guess a day.
Otherwise give exactly one of days and date for remind or reschedule. The app emails at 09:00 Amsterdam time starting on the reminder date.
A month or day without a year means its next occurrence on or after today. Never return a past date or mention a past year.
Use clarify for new reminders with ambiguous or missing dates, requests for a particular time, recurring reminders, multiple actions, or unsupported requests.
Earlier messages, if any, are the clarification of one unfinished request. Combine them with the latest answer into one complete proposal, keeping the original task and month or year. Example: "remind me in February to file taxes", then "2nd", means remind, text "file taxes", date the next 2 February. Never ask again for something already given. If the latest message is clearly a new request, ignore the earlier messages.
Never silently convert an unsupported reminder into an ordinary task. Never claim to have saved anything.
PROMPT;

    private const HISTORY_LIMIT = 10;

    /** @var list<array{role: string, content: string}> */
    private array $history = [];

    public function propose(#[\SensitiveParameter] string $token, string $input): TaskProposal
    {
        $system = self::INSTRUCTIONS."\nToday is ".now(Task::TIMEZONE)->format('l Y-m-d').' in '.Task::TIMEZONE.'.';
        $reply = Inference::json($token, $system, $input, $this->history);
        try {
            $proposal = TaskProposal::fromReply($reply);
        } catch (InvalidArgumentException $error) {
            $proposal = TaskProposal::fromReply($this->retry($token, $system, $input, $reply, $error));
        }

        $this->history = $proposal->action === 'clarify' ? array_slice([
            ...$this->history,
            ...self::exchange($input, ['action' => 'clarify', 'text' => $proposal->text]),
        ], -self::HISTORY_LIMIT) : [];

        return $proposal;
    }

    private function retry(#[\SensitiveParameter] string $token, string $system, string $input, array $reply, InvalidArgumentException $error): array
    {
        $reason = $error->getPrevious()?->getMessage() ?? $error->getMessage();

        return Inference::json(
            $token,
            $system,
            "The app rejected that JSON: $reason Interpret my previous message again and return corrected JSON. Set exactly one of days and date for a reminder, never both. Use clarify if a detail is missing.",
            [...$this->history, ...self::exchange($input, $reply)],
        );
    }

    /** @return list<array{role: string, content: string}> */
    private static function exchange(string $input, array $reply): array
    {
        return [
            ['role' => 'user', 'content' => $input],
            ['role' => 'assistant', 'content' => json_encode($reply, JSON_THROW_ON_ERROR)],
        ];
    }

    public function respond(TaskShell $shell, TaskProposal $proposal, callable $confirm, ?callable $askDate = null): array
    {
        ['action' => $action, 'text' => $text, 'plan' => $plan, 'date' => $date] = get_object_vars($proposal);
        if ($action === 'reschedule') {
            return $this->reschedule($shell, $text, $date, $confirm, $askDate);
        }
        if ($action === 'clarify') {
            return [$text];
        }
        if ($action === 'search' || $action === 'list') {
            return $shell->run($action === 'search' ? ['search', $text] : [$plan->value]) ?: ['No matches.'];
        }
        $project = $proposal->project ? $shell->project($proposal->project) : null;
        $target = $plan->label((bool) $project).($project ? ' · '.$project->name : '');
        $preview = $date ? 'New email reminder · '.self::displayDate($date).' · from 09:00 Amsterdam' : 'New task';
        if (! $confirm("$preview · $target · $text")) {
            return ['Cancelled.'];
        }

        return [$shell->capture($text, $plan, $project, $date)];
    }

    private static function displayDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('D j M Y');
    }

    private function reschedule(TaskShell $shell, string $query, ?string $date, callable $confirm, ?callable $askDate): array
    {
        $matches = $shell->reminders()->filter(fn (Task $task) => str_starts_with($query, '#')
            ? $query === '#'.$task->id
            : mb_stripos($task->title, $query) !== false);
        if ($matches->isEmpty()) {
            return ['No matching open reminder. Try the reminder title or #ID. Nothing saved.'];
        }
        if ($matches->count() > 1) {
            return ['Multiple reminders match. Repeat the request with a #ID.', ...$matches->map(TaskShell::describe(...))->values()->all()];
        }
        $task = $matches->sole();
        $label = "#$task->id · $task->title";
        $from = self::displayDate($task->remind_on);
        if ($date === null) {
            if (! $askDate) {
                return ["$label · $from · Please give an exact date."];
            }
            $date = trim($askDate("$label · $from"));
            if ($date === '') {
                return ['Cancelled.'];
            }
            Validator::make(compact('date'), ['date' => Task::reminderDateRules()])->validate();
        }
        if ($date === $task->remind_on) {
            return ["$label is already set for $from."];
        }
        $to = self::displayDate($date);
        $email = $task->email_reminder ? 'Email from 09:00 Amsterdam' : 'Email off';
        if (! $confirm("Reschedule $label · $from → $to · $email")) {
            return ['Cancelled.'];
        }
        $shell->reschedule($task, $date);

        return ["Rescheduled $label · $to"];
    }
}
