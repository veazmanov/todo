<?php

namespace App\Console\Terminal;

use App\Enums\PlanningDestination;
use App\Models\Task;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class TaskAgent
{
    private const ENDPOINT = 'https://inference.hetzner.com/v1/chat/completions';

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
Use clarify for new reminders with ambiguous or missing dates, requests for a particular time, recurring reminders, multiple actions, or unsupported requests.
Never silently convert an unsupported reminder into an ordinary task. Never claim to have saved anything.
PROMPT;

    public function propose(#[\SensitiveParameter] string $token, string $input): array
    {
        $today = now(Task::TIMEZONE);
        $system = self::INSTRUCTIONS."\nToday is ".$today->format('l Y-m-d').' in '.Task::TIMEZONE.'.';
        try {
            $response = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->post(self::ENDPOINT, [
                    'model' => config('todo.model'),
                    'reasoning_effort' => 'low',
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $input],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Cannot reach Hetzner Inference. Nothing saved.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Hetzner Inference returned HTTP '.$response->status().'. Check the token, model and usage cap.');
        }
        $content = $response->json('choices.0.message.content');
        $proposal = is_string($content) ? json_decode($content, true) : null;
        $validator = Validator::make(is_array($proposal) ? $proposal : [], [
            'action' => 'required|in:add,remind,reschedule,search,list,clarify',
            'text' => ['required_unless:action,list', 'nullable', 'string', 'max:255', 'not_regex:/\p{C}/u'],
            'plan' => ['required_if:action,list', 'nullable', Rule::enum(PlanningDestination::class)],
            'project' => ['nullable', 'string', 'max:255', 'not_regex:/\p{C}/u'],
            'days' => 'nullable|integer|min:0|max:36500',
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString()],
        ]);
        if ($validator->fails()) {
            throw new InvalidArgumentException('Could not interpret that request. Try a short task and a date.');
        }
        $data = $validator->validated();
        $action = $data['action'];
        $date = $data['date'] ?? null;
        $days = $data['days'] ?? null;
        if ($action === 'remind' || ($action === 'reschedule' && ($date !== null || $days !== null))) {
            if (($date === null) === ($days === null)) {
                throw new InvalidArgumentException('Give one reminder date.');
            }
            $date ??= $today->addDays((int) $days)->toDateString();
        } elseif ($date !== null || $days !== null) {
            throw new InvalidArgumentException('Unclear reminder date. Try “remind me in 2 days to …”.');
        }

        return [
            'action' => $action,
            'text' => trim($data['text'] ?? ''),
            'plan' => $action === 'remind' ? PlanningDestination::Today : PlanningDestination::from($data['plan'] ?? 'inbox'),
            'project' => $data['project'] ?? null,
            'date' => $date,
        ];
    }

    public function respond(TaskShell $shell, array $proposal, callable $confirm, ?callable $askDate = null): array
    {
        ['action' => $action, 'text' => $text, 'plan' => $plan, 'date' => $date] = $proposal;
        if ($action === 'reschedule') {
            return $this->reschedule($shell, $text, $date, $confirm, $askDate);
        }
        if ($action === 'clarify') {
            return [$text];
        }
        if ($action === 'search' || $action === 'list') {
            return $shell->run($action === 'search' ? ['search', $text] : [$plan->value]) ?: ['No matches.'];
        }
        $project = $proposal['project'] ? $shell->project($proposal['project']) : null;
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
            Validator::make(compact('date'), ['date' => ['date_format:Y-m-d', 'after_or_equal:'.Task::today()]])->validate();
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
