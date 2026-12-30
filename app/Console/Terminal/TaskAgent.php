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
action: "remind", "add", "search", "list", or "clarify".
text: the task title without the command or scheduling phrase, literal search phrase, or a short clarification question.
plan: "inbox", "today", "this-week", "someday", "maybe". Default inbox. Use today for reminders.
project: explicit project name only, otherwise null.
days: integer number of calendar days from today for relative reminders (tomorrow=1, a week=7), otherwise null.
date: YYYY-MM-DD for an absolute reminder, otherwise null.
For a reminder give exactly one of days and date. The app emails at 09:00 Amsterdam time starting on the reminder date.
Use clarify for ambiguous or missing dates, requests for a particular time, recurring reminders, multiple actions, or unsupported requests.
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
            'action' => 'required|in:add,remind,search,list,clarify',
            'text' => ['required_unless:action,list', 'nullable', 'string', 'max:255', 'not_regex:/\p{C}/u'],
            'plan' => ['required_if:action,list', Rule::enum(PlanningDestination::class)],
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
        if ($action === 'remind') {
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

    public function respond(TaskShell $shell, array $proposal, callable $confirm): array
    {
        ['action' => $action, 'text' => $text, 'plan' => $plan, 'date' => $date] = $proposal;
        if ($action === 'clarify') {
            return [$text];
        }
        if ($action === 'search' || $action === 'list') {
            return $shell->run($action === 'search' ? ['search', $text] : [$plan->value]) ?: ['No matches.'];
        }
        $project = $proposal['project'] ? $shell->project($proposal['project']) : null;
        $target = $plan->label((bool) $project).($project ? ' · '.$project->name : '');
        $preview = $date ? "Email reminder · $date · from 09:00 Amsterdam" : 'New task';
        if (! $confirm("$preview · $target · $text")) {
            return ['Cancelled.'];
        }

        return [$shell->capture($text, $plan, $project, $date)];
    }
}
