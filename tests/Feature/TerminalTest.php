<?php

use App\Console\TaskBoard;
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
