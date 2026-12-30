<?php

use App\Console\Terminal\ProjectRenamer;
use App\Console\Terminal\TaskBoard;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Http;

test('project rename suggestions send only names and update selected actual names without moving tasks', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Gift Ideas', 'goal' => 'Secret context']);
    $task = $project->tasks()->create(['title' => 'Private task']);
    $archive = $user->todoLists()->create(['name' => 'Past Work', 'finished_at' => now()]);
    $user->inbox();
    $rename = new ProjectRenamer($user);
    $original = $rename->projects()->pluck('name', 'id')->all();
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"names":["gift-ideas","past-work"]}']]]])]);
    $names = $rename->suggest('fake', $original);
    Http::assertSent(fn ($request) => $request['messages'][1]['content'] === '["Gift Ideas","Past Work"]');
    $rename->apply($original, [$project->id => $names[$project->id]]);
    expect($project->fresh()->name)->toBe('gift-ideas');
    expect($task->fresh()->project_id)->toBe($project->id);
    expect($archive->fresh()->name)->toBe('Past Work');
});

test('bulk renaming rejects collisions, invalid names, stale edits, system lists and foreign projects atomically', function () {
    $user = User::factory()->create();
    $rename = new ProjectRenamer($user);
    $one = $user->todoLists()->create(['name' => 'One']);
    $two = $user->todoLists()->create(['name' => 'Two']);
    $foreign = User::factory()->create()->todoLists()->create(['name' => 'Other']);
    $original = $rename->projects()->pluck('name', 'id')->all();
    foreach ([[$one->id => 'two'], [$one->id => 'x', $two->id => 'x'], [$one->id => 'bad--name'], [$user->inbox()->id => 'new'], [$foreign->id => 'new']] as $changes) {
        expect(fn () => $rename->apply($original, $changes))->toThrow(InvalidArgumentException::class);
    }
    $two->update(['name' => 'Changed']);
    expect(fn () => $rename->apply($original, [$one->id => 'first', $two->id => 'second']))->toThrow(InvalidArgumentException::class);
    expect($one->fresh()->name)->toBe('One');
});

test('project archive and restore preserve tasks and exclude system lists', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $board->createProject('Work');
    $board->add($project, 'Example');
    $board->toggleArchive($board->rows(null)->sole());
    expect($board->rows(null))->toBeEmpty();
    $archived = $board->rows(null, true)->sole();
    expect($archived->id)->toBe($project->id);
    $board->toggleArchive($archived);
    expect($board->rows(null)->sole()->name)->toBe('Work');
    expect($project->tasks()->sole()->title)->toBe('Example');
    expect(fn () => $board->toggleArchive($user->inbox()))->toThrow(ModelNotFoundException::class);
});
