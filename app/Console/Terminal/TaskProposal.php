<?php

namespace App\Console\Terminal;

use App\Enums\PlanningDestination;
use App\Models\Task;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class TaskProposal
{
    public function __construct(
        public string $action,
        public string $text,
        public PlanningDestination $plan = PlanningDestination::Inbox,
        public ?string $project = null,
        public ?string $date = null,
    ) {}

    /** @param array<array-key, mixed> $reply Untrusted model output. */
    public static function fromReply(array $reply): self
    {
        try {
            $data = Validator::make($reply, [
                'action' => 'required|in:add,remind,reschedule,search,list,clarify',
                'text' => ['required_unless:action,list', 'nullable', 'string', 'max:255', 'not_regex:/\p{C}/u'],
                'plan' => ['required_if:action,list', 'nullable', Rule::enum(PlanningDestination::class)],
                'project' => ['nullable', 'string', 'max:255', 'not_regex:/\p{C}/u'],
                'days' => 'nullable|integer|min:0|max:36500',
                'date' => ['nullable', ...Task::reminderDateRules()],
            ])->validate();
        } catch (ValidationException $error) {
            throw new InvalidArgumentException('Could not interpret that request. Try a short task and a date.', previous: $error);
        }
        $action = $data['action'];
        $date = $data['date'] ?? null;
        $days = $data['days'] ?? null;
        if ($action === 'remind' || ($action === 'reschedule' && ($date !== null || $days !== null))) {
            if (($date === null) === ($days === null)) {
                throw new InvalidArgumentException('Give one reminder date.');
            }
            $date ??= now(Task::TIMEZONE)->addDays((int) $days)->toDateString();
        } elseif ($date !== null || $days !== null) {
            throw new InvalidArgumentException('Unclear reminder date. Try “remind me in 2 days to …”.');
        }

        return new self(
            action: $action,
            text: trim($data['text'] ?? ''),
            plan: $action === 'remind' ? PlanningDestination::Today : PlanningDestination::from($data['plan'] ?? 'inbox'),
            project: $data['project'] ?? null,
            date: $date,
        );
    }
}
