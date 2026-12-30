<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\TaskAgent;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskShell;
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
        expect($preview)->toContain('2027-01-01', '09:00 Amsterdam', 'check on the VPS logs');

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
})->with(['not JSON', '{"action":"delete","text":"all"}', '{"action":"remind","text":"test"}', '{"action":"remind","days":-1,"text":"test"}', '{"action":"add","text":"test\\u001b[0m"}']);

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
