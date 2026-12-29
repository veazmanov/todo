<?php

use App\Console\Terminal\TaskBoard;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('terminal access requires the configured login', function () {
    config(['todo.login' => 'different-login', 'todo.user_id' => User::factory()->create()->id]);
    $this->artisan('todo')->assertFailed();
});

test('terminal planning and projects share tasks and preserve notes', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $user->todoLists()->create(['name' => 'Writing']);
    $board->add($project, 'Draft');
    expect($board->rows(null)->sole()->open_project_tasks_count)->toBe(1);
    $task = $board->rows($project)->sole();
    expect($task->project_id)->toBe($project->id);
    $task->moveTo($board->planning('today'), $project);
    $task->update(['note_entries' => [['title' => 'One', 'body' => 'Keep'], ['title' => 'Two', 'body' => 'Old']]]);
    $board->saveNote($board->rows($project)->sole(), 1, 'New');
    expect(array_column($task->refresh()->noteEntries(), 'body'))->toBe(['Keep', 'New']);
    $board->rename($board->rows($board->planning('today'))->sole(), 'Revised');
    expect($task->refresh()->title)->toBe('Revised');
    $task->update(['blocked' => true, 'blocked_reason' => 'Review']);
    $board->complete($board->rows($project)->sole());
    expect($task->refresh()->isComplete())->toBeTrue()
        ->and($task->blocked)->toBeFalse()
        ->and($board->rows($project))->toBeEmpty();
});

test('terminal rejects stale edits and foreign tasks and lists', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $other = User::factory()->create()->inbox();
    $foreign = $other->tasks()->create(['title' => 'Private']);
    expect(fn () => $board->complete($foreign))->toThrow(ModelNotFoundException::class);
    expect(fn () => $board->add($other, 'No'))->toThrow(ModelNotFoundException::class);
    expect(fn () => $board->rows($other))->toThrow(ModelNotFoundException::class);
    $inbox = $user->inbox();
    $board->add($inbox, 'Original');
    $task = $board->rows($inbox)->sole();
    $task->fresh()->update(['title' => 'Web']);
    expect(fn () => $board->rename($task, 'Terminal'))->toThrow(RuntimeException::class);
    expect($task->refresh()->title)->toBe('Web');
});

test('terminal moves keep project subtrees together and distinguish Maybe from Today', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $user->todoLists()->create(['name' => 'Writing']);
    $board->add($project, 'Draft');
    $task = $board->rows($project)->sole();
    $child = $project->tasks()->create(['title' => 'Outline', 'parent_id' => $task->id]);

    foreach (['maybe', 'today', 'maybe', 'this-week', 'inbox'] as $key) {
        $board->move($task, $key);
        $target = $key === 'inbox' ? $project : $board->planning($key === 'maybe' ? 'today' : $key);
        $task = $board->rows($target)->sole();
        expect($task->todo_list_id)->toBe($target->id)
            ->and($task->project_id)->toBe($project->id)
            ->and($task->maybe_on)->toBe($key === 'maybe' ? Task::today() : null)
            ->and($child->refresh()->todo_list_id)->toBe($target->id)
            ->and($child->parent_id)->toBe($task->id);
    }
});

test('terminal moves standalone tasks to inbox and rejects foreign moves', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $task = $user->planningList('this-week')->tasks()->create(['title' => 'Read']);
    $other = new TaskBoard(User::factory()->create());
    expect(fn () => $other->move($task, 'today'))->toThrow(ModelNotFoundException::class);
    $board->move($task->refresh(), 'inbox');
    expect($board->rows($user->inbox())->sole()->id)->toBe($task->id);
});

test('web and terminal edits preserve the same task across planning, notes and completion', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $inbox = $user->inbox();
    $board->add($inbox, 'Draft');
    $task = $board->rows($inbox)->sole();

    $this->actingAs($user)->patchJson(route('tasks.plan', $task), ['destination' => 'maybe'])->assertUnprocessable();
    $board->move($task, 'maybe');
    $this->get('/today')->assertSee('Draft');
    $this->patch(route('tasks.plan', $task), ['destination' => 'today'])->assertSessionHas('moved_to', 'For sure');

    $today = $user->planningList('today');
    $shown = $board->rows($today)->sole();
    expect($shown->maybe_on)->toBeNull();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Outline', 'notes' => 'From web'])->assertOk();
    expect(fn () => $board->saveNote($shown, 0, 'Stale'))->toThrow(RuntimeException::class, 'Task changed');
    $current = $board->rows($today)->sole();
    expect($current->noteEntries()[0]['body'])->toBe('From web');
    $board->saveNote($current, 0, 'From terminal');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Final'])->assertOk();
    $ready = $board->rows($today)->sole();
    expect($ready->notes)->toBeNull()
        ->and($ready->noteEntries()[0]['body'])->toBe('From terminal');
    $board->complete($ready);
    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    expect($board->rows($today)->sole()->title)->toBe('Final');
});
