<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\TaskAgent;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskProposal;
use App\Console\Terminal\TaskShell;
use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskReminder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

test('shell captures and completes tasks in the right project without losing literal text', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'My Essays']);
    $shell = new TaskShell($user);
    $title = 'Read "Kant" & $HOME; +text @word';
    $shell->run(['add', $title, '+My Essays', '@week']);
    $task = $user->tasks()->sole();
    expect($task->project_id)->toBe($project->id)
        ->and($task->title)->toBe($title)
        ->and($shell->run(['week']))->toHaveCount(1)
        ->and($shell->run(['today']))->toBeEmpty()
        ->and($shell->run(['projects'])[0])->toContain('My Essays');
    $shell->run([(string) $task->id, 'done']);
    expect($task->fresh()->isComplete())->toBeTrue();
    $shell->run(['add', 'Later']);
    expect($shell->run(['inbox'])[0])->toContain('Later');
});

test('shell rejects unknown and ambiguous projects, invalid plans and foreign ids', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $foreign = $other->inbox()->tasks()->create(['title' => 'Personal']);
    $shell = new TaskShell($user);
    foreach (['Garden', 'garden'] as $name) {
        $user->todoLists()->create(compact('name'));
    }
    foreach ([['add', 'test', '+garden'], ['add', 'test', '+missing'], ['add', 'test', '@soon'], [(string) $foreign->id, 'done']] as $args) {
        expect(fn () => $shell->run($args))->toThrow(InvalidArgumentException::class);
    }
    expect($shell->run(['search', 'Personal']))->toBeEmpty()
        ->and($user->tasks()->count())->toBe(0)
        ->and($foreign->fresh()->isComplete())->toBeFalse();
});

test('global search and inspector find notes, ideas, projects and subtasks for the owner', function () {
    $user = User::factory()->create();
    $user->ideas()->create(['title' => 'Spinoza']);
    $user->todoLists()->create(['name' => 'Spinoza seminar']);
    $list = $user->inbox();
    $parent = $list->tasks()->create(['title' => 'Read', 'notes' => 'On Spinoza']);
    $list->tasks()->create(['title' => 'Spinoza chapter', 'parent_id' => $parent->id]);
    $shell = new TaskShell($user);
    expect($shell->run(['search', 'spinoza']))->toHaveCount(4)
        ->and(TaskBrowser::details($parent))->toContain('[ ] Spinoza chapter', 'On Spinoza', 'Inbox')
        ->and(KeyBindings::commands(false, false, true))->toHaveKey('x')
        ->and(KeyBindings::commands(false, true, true))->not->toHaveKey('x');
});

test('agent preview uses calendar days, requires confirmation and activates the existing email reminder', function () {
    Notification::fake();
    $this->travelTo(now(Task::TIMEZONE)->setDate(2026, 12, 30)->setTime(16, 0));
    $user = User::factory()->create(['email_verified_at' => now()]);
    $shell = new TaskShell($user);
    $agent = new TaskAgent;
    $prompt = 'remind me in 2 days to check on the VPS logs';
    Http::fake(['https://inference.hetzner.com/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'action' => 'remind', 'text' => 'check on the VPS logs', 'days' => 2, 'date' => null, 'plan' => 'today', 'project' => null,
    ])]]]])]);
    $proposal = $agent->propose('fake-token', $prompt);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer fake-token') && $request['messages'][1]['content'] === $prompt);
    $agent->respond($shell, $proposal, function ($preview) {
        expect($preview)->toContain('Fri 1 Jan 2027', '09:00 Amsterdam', 'check on the VPS logs');

        return false;
    });
    expect($user->tasks()->count())->toBe(0);
    $agent->respond($shell, $proposal, fn () => true);
    expect($user->tasks()->sole()->email_reminder)->toBeTrue()
        ->and($shell->run(['scheduled'])[0])->toContain('2027-01-01')
        ->and($shell->run(['today']))->toBeEmpty();
    $this->travelTo(now(Task::TIMEZONE)->setDate(2027, 1, 1)->setTime(8, 59));
    $this->artisan('tasks:remind')->assertSuccessful();
    Notification::assertNothingSent();
    $this->travel(1)->minute();
    $this->artisan('tasks:remind')->assertSuccessful();
    Notification::assertSentTo($user, TaskReminder::class);
    expect($shell->run(['today'])[0])->toContain('VPS logs');
});

test('agent rejects malformed, unsafe and ambiguous proposals', function (string $reply) {
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => $reply]]]])]);
    expect(fn () => (new TaskAgent)->propose('fake', 'test'))->toThrow(InvalidArgumentException::class);
    Http::assertSentCount(2);
})->with(['not JSON', '{"action":"delete","text":"all"}', '{"action":"remind","text":"test"}', '{"action":"remind","days":-1,"text":"test"}', '{"action":"add","text":"test\\u001b[0m"}']);

test('agent remembers a clarification until the request is complete', function () {
    $this->travelTo('2026-12-30 12:00:00');
    $reply = fn (array $proposal) => Http::response(['choices' => [['message' => ['content' => json_encode($proposal)]]]]);
    $question = ['action' => 'clarify', 'text' => 'Which day in February?'];
    Http::fakeSequence()
        ->pushResponse($reply($question))
        ->pushResponse($reply(['action' => 'remind', 'text' => 'file the FOI request', 'date' => '2027-02-02']))
        ->pushResponse($reply(['action' => 'add', 'text' => 'buy milk']));
    $agent = new TaskAgent;

    $agent->propose('fake', 'remind me in February to file the FOI request');
    expect(get_object_vars($agent->propose('fake', '2nd')))->toMatchArray(['action' => 'remind', 'text' => 'file the FOI request', 'date' => '2027-02-02']);
    $agent->propose('fake', 'buy milk');

    $conversations = Http::recorded()->map(fn ($exchange) => array_slice($exchange[0]['messages'], 1))->all();
    expect($conversations)->toBe([
        [['role' => 'user', 'content' => 'remind me in February to file the FOI request']],
        [
            ['role' => 'user', 'content' => 'remind me in February to file the FOI request'],
            ['role' => 'assistant', 'content' => json_encode($question)],
            ['role' => 'user', 'content' => '2nd'],
        ],
        [['role' => 'user', 'content' => 'buy milk']],
    ]);
});

test('agent sends an invalid reply back once with the reason', function (array $invalid, string $reason) {
    $this->travelTo('2026-12-30 12:00:00');
    $reply = fn (array $proposal) => Http::response(['choices' => [['message' => ['content' => json_encode($proposal)]]]]);
    Http::fakeSequence()
        ->pushResponse($reply($invalid))
        ->pushResponse($reply(['action' => 'remind', 'text' => 'file taxes', 'date' => '2027-02-02']));

    expect((new TaskAgent)->propose('fake', 'remind me on 2 February to file taxes')->date)->toBe('2027-02-02');

    $messages = Http::recorded()->last()[0]['messages'];
    expect($messages)->toHaveCount(4)
        ->and($messages[1]['content'])->toBe('remind me on 2 February to file taxes')
        ->and($messages[2]['content'])->toBe(json_encode($invalid))
        ->and($messages[3]['content'])->toContain($reason);
})->with([
    'past date' => [['action' => 'remind', 'text' => 'file taxes', 'date' => '2026-02-02'], 'after or equal to 2026-12-30'],
    'both days and date' => [['action' => 'remind', 'text' => 'file taxes', 'days' => 34, 'date' => '2027-02-02'], 'Give one reminder date.'],
]);

test('agent reports a rejected inference token without echoing provider content', function () {
    Http::fake(['*' => Http::response('private response', 401)]);
    expect(fn () => (new TaskAgent)->propose('fake', 'test'))->toThrow(RuntimeException::class, 'HTTP 401');
});

test('project creation trims names and rejects duplicates only within the current open projects', function () {
    User::factory()->create()->todoLists()->create(['name' => 'Gift Ideas']);
    $user = User::factory()->create();
    $shell = new TaskShell($user);
    expect($shell->run(['project', ' Gift Ideas ']))->toBe(['Created Gift Ideas']);
    foreach (['gift ideas', ' ', str_repeat('x', 256)] as $name) {
        expect(fn () => $shell->run(['project', $name]))->toThrow(ValidationException::class);
    }
    expect($user->openProjects()->sole()->name)->toBe('Gift Ideas');
});

test('agent asks for a missing day and moves only the confirmed reminder', function () {
    $this->travelTo(now(Task::TIMEZONE)->setDate(2026, 12, 30));
    $user = User::factory()->create();
    $task = $user->inbox()->tasks()->create(['title' => 'Check in to Ryanair flight', 'notes' => 'Keep this', 'remind_on' => '2027-03-01', 'email_reminder' => true]);
    $task->forceFill(['reminder_sent_at' => now()])->save();
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Ryanair', 'remind_on' => '2027-03-01']);
    $agent = new TaskAgent;
    $shell = new TaskShell($user);
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"action":"reschedule","text":"ryanair","plan":null}']]]])]);
    $proposal = $agent->propose('fake', 'My Ryanair reminder should be in January not March');
    $ask = function ($label) {
        expect($label)->toContain('Check in to Ryanair flight', 'Mon 1 Mar 2027');

        return '2027-01-03';
    };
    expect($agent->respond($shell, $proposal, fn () => false, $ask))->toBe(['Cancelled.']);
    expect($task->fresh()->remind_on)->toBe('2027-03-01');
    $agent->respond($shell, $proposal, function ($preview) {
        expect($preview)->toContain('Mon 1 Mar 2027 → Sun 3 Jan 2027', '09:00 Amsterdam');

        return true;
    }, $ask);
    $updated = $user->tasks()->sole();
    expect($updated->id)->toBe($task->id)
        ->and($updated->notes)->toBe('Keep this')
        ->and($updated->remind_on)->toBe('2027-01-03')
        ->and($updated->email_reminder)->toBeTrue()
        ->and($updated->reminder_sent_at)->toBeNull();
});

test('agent never guesses between reminders or overwrites a concurrent change', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $one = $list->tasks()->create(['title' => 'Flight one', 'remind_on' => '2030-07-01']);
    $two = $list->tasks()->create(['title' => 'Flight two', 'remind_on' => '2030-07-02']);
    $shell = new TaskShell($user);
    $agent = new TaskAgent;
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"action":"reschedule","text":"flight","days":2}']]]])]);
    $proposal = $agent->propose('fake', 'move flight to day after tomorrow');
    $never = fn () => throw new LogicException('Unexpected confirmation');
    expect($agent->respond($shell, $proposal, $never)[0])->toContain('Multiple reminders');
    $proposal = new TaskProposal('reschedule', 'missing', date: $proposal->date);
    expect($agent->respond($shell, $proposal, $never)[0])->toContain('No matching');
    $proposal = new TaskProposal('reschedule', '#'.$two->id, date: $proposal->date);
    expect(fn () => $agent->respond($shell, $proposal, function () use ($two) {
        $two->update(['remind_on' => '2031-02-01']);

        return true;
    }))->toThrow(TaskChangedException::class);
    expect($two->fresh()->remind_on)->toBe('2031-02-01');
    expect($one->fresh()->remind_on)->toBe('2030-07-01');
});

test('inspector subtasks append in order without changing their parent or project', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Research']);
    $shell = new TaskShell($user);
    $shell->run(['add', 'Read', '+Research', '@today']);
    $parent = $user->tasks()->sole();
    $parent->update(['notes' => 'Keep this', 'remind_on' => '2030-01-02']);
    $before = $parent->fresh()->getAttributes();
    $shell->addSubtask($parent, ' First ');
    $shell->addSubtask($parent, 'Second');
    $children = $parent->subtasks()->get();
    expect($children->pluck('title')->all())->toBe(['First', 'Second']);
    foreach ($children as $child) {
        expect($child->project_id)->toBe($project->id)
            ->and($child->todo_list_id)->toBe($parent->todo_list_id)
            ->and($child->remind_on)->toBeNull();
    }
    expect($parent->fresh()->getAttributes())->toBe($before);
});

test('subtask entry rejects invalid titles and stale, completed or foreign parents', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent'])->refresh();
    $shell = new TaskShell($user);
    foreach ([' ', str_repeat('x', 256)] as $title) {
        expect(fn () => $shell->addSubtask($parent, $title))->toThrow(ValidationException::class);
    }
    $other = new TaskShell(User::factory()->create());
    expect(fn () => $other->addSubtask($parent, 'Private'))->toThrow(TaskUnavailableException::class);
    $parent->fresh()->update(['title' => 'Changed']);
    expect(fn () => $shell->addSubtask($parent, 'Stale'))->toThrow(TaskChangedException::class);
    $parent->fresh()->update(['completed_at' => now()]);
    expect(fn () => $shell->addSubtask($parent, 'Closed'))->toThrow(TaskUnavailableException::class);
    expect($parent->subtasks()->count())->toBe(0);
});

test('destination flags capture tasks and keep maybe separate from someday', function () {
    $user = User::factory()->create();
    $shell = new TaskShell($user);
    $shell->run(['--maybe', 'Read another chapter']);
    $shell->run(['--someday', 'Write a book']);
    expect($shell->run(['maybe']))->toBe($shell->run(['today']))->toHaveCount(1);
    expect($shell->run(['maybe'])[0])->toContain('Read another chapter', 'if time permits');
    expect($shell->run(['someday'])[0])->toContain('Write a book');
    expect(fn () => $shell->run(['--maybe', 'Conflict', '@week']))->toThrow(InvalidArgumentException::class);
    expect(fn () => $shell->run(['--maybe']))->toThrow(ValidationException::class);
    expect($user->tasks()->count())->toBe(2);
});
