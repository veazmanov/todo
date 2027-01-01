<?php

use App\Console\Terminal\IdeaBoard;
use App\Console\Terminal\KeyBindings;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

test('ideas are searchable and recoverable without creating tasks or lists', function () {
    $user = User::factory()->create();
    $board = new IdeaBoard($user);
    $idea = $board->add('  On quiet  ');
    $board->edit($idea, ['notes' => 'An afternoon in Zürich', 'tags' => ['essays', 'travel']]);
    foreach (['QUIET', 'ZÜRICH', 'travel'] as $term) {
        expect($board->rows(search: $term)->sole()->id)->toBe($idea->id);
    }
    $board->archive($idea->refresh());
    expect($board->rows())->toBeEmpty();
    $board->archive($board->rows(archived: true)->sole());
    expect($board->rows()->sole()->title)->toBe('On quiet')
        ->and($user->tasks()->count())->toBe(0)
        ->and($user->todoLists()->count())->toBe(0)
        ->and(KeyBindings::commands(false, false, false)['gd'])->toBe('Open Ideas');
});

test('idea ownership and active project boundaries are enforced', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $board = new IdeaBoard($user);
    $idea = $board->add('Private');
    $foreign = new IdeaBoard($other);
    expect($foreign->rows())->toBeEmpty();
    expect(fn () => $foreign->edit($idea, ['title' => 'No']))->toThrow(ModelNotFoundException::class);
    expect(fn () => $foreign->promote($idea, true))->toThrow(ModelNotFoundException::class);
    foreach ([$other->todoLists()->create(['name' => 'Foreign']), $user->inbox(), $user->todoLists()->create(['name' => 'Finished', 'finished_at' => now()])] as $invalid) {
        expect(fn () => $board->link($idea, $invalid->id))->toThrow(ValidationException::class);
    }
    expect($board->projects())->toBeEmpty();
    expect(fn () => $board->add('   '))->toThrow(ValidationException::class);
    expect(fn () => $board->edit($idea, ['tags' => ['same', 'Same']]))->toThrow(ValidationException::class);
});

test('promotion preserves the idea and copies notes and tags to the selected task destination', function (bool $link) {
    $user = User::factory()->create();
    $board = new IdeaBoard($user);
    $idea = $board->add('A walk');
    $board->edit($idea, ['notes' => 'Follow the river', 'tags' => ['outside']]);
    if ($link) {
        $project = $user->todoLists()->create(['name' => 'Weekend']);
        $board->link($idea->refresh(), $project->id);
        expect($board->rows(search: 'weekend')->sole()->id)->toBe($idea->id);
    }
    $task = $board->promote($idea->refresh(), false);
    expect($task->list->id)->toBe($link ? $project->id : $user->inbox()->id)
        ->and($task->project_id)->toBe($link ? $project->id : null)
        ->and($task->noteEntries()[0]['body'])->toBe('Follow the river')
        ->and($task->tags)->toBe(['outside'])
        ->and($board->rows())->toBeEmpty()
        ->and($board->rows(true)->sole()->id)->toBe($idea->id);
    expect(fn () => $board->promote($idea, false))->toThrow(ValidationException::class);
    expect($user->tasks()->count())->toBe(1);
})->with([true, false]);

test('stale edits fail and project promotion uses the latest notes', function () {
    $user = User::factory()->create();
    $board = new IdeaBoard($user);
    $idea = $board->add('A study');
    $board->edit($idea, ['notes' => 'New angle']);
    expect(fn () => $board->edit($idea, ['notes' => 'Overwrite']))->toThrow(ValidationException::class);
    $project = $board->promote($idea->refresh(), true);
    expect($project->name)->toBe('A study')
        ->and($project->note_entries[0]['body'])->toBe('New angle')
        ->and($board->rows(true)->sole()->project_id)->toBe($project->id);
    $project->delete();
    expect($idea->refresh()->project_id)->toBeNull()->and($idea->notes)->toBe('New angle');
});
