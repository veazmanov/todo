<?php

use App\Console\Terminal\TaskBoard;
use App\Console\Terminal\TaskShell;
use App\Enums\PlanningDestination;
use App\Exceptions\InvalidTaskMoveException;
use App\Exceptions\TaskChangedException;
use App\Models\User;

test('moving an inbox task keeps hidden rows and subtasks in their original slots', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $list = $user->inbox();
    $board->add($list, 'First');
    $list->tasks()->create(['title' => 'Later', 'position' => 1, 'remind_on' => now()->addWeek()->toDateString()]);
    $list->tasks()->create(['title' => 'Done', 'position' => 2, 'completed_at' => now()]);
    $board->add($list, 'Last');
    $child = $board->addSubtask($board->rows($list)->first(), 'Child');
    $board->reorder($list, $board->rows($list), 0, 1);
    expect($list->tasks()->whereNull('parent_id')->pluck('title')->all())->toBe(['Last', 'Later', 'Done', 'First']);
    expect($child->fresh()->position)->toBe(0);
    $board->reorder($list, $board->rows($list), 1, 1);
    expect($board->rows($list)->pluck('title')->all())->toBe(['Last', 'First']);
    $board->reorder($list, $board->rows($list), 1, -1);
    expect($board->rows($list)->pluck('title')->all())->toBe(['First', 'Last']);
});

test('a stale inbox cannot overwrite a concurrent reorder', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $list = $user->inbox();
    $board->add($list, 'A');
    $board->add($list, 'B');
    $rows = $board->rows($list);
    $board->reorder($list, $rows, 0, 1);
    expect(fn () => $board->reorder($list, $rows, 0, 1))->toThrow(TaskChangedException::class);
    expect($board->rows($list)->pluck('title')->all())->toBe(['B', 'A']);
});

test('planning lists insert relative to selection and undo the last change', function (string $destination) {
    $board = new TaskBoard(User::factory()->create());
    $list = $board->planning(PlanningDestination::from($destination));
    $board->insert($list, collect(), 0, false, 'First');
    $board->insert($list, $board->rows($list), 0, false, 'Last');
    $board->insert($list, $board->rows($list), 1, true, 'Middle');
    $titles = fn () => $board->rows($list)->pluck('title')->all();
    expect($titles())->toBe(['First', 'Middle', 'Last']);
    $board->reorder($list, $board->rows($list), 1, -1);
    expect($titles())->toBe(['Middle', 'First', 'Last']);
    $board->undo();
    expect($titles())->toBe(['First', 'Middle', 'Last']);
    $board->rename($board->rows($list)[1], 'Edit');
    $board->undo();
    expect($titles())->toBe(['First', 'Middle', 'Last']);
    $board->insert($list, $board->rows($list), 0, true, 'Extra');
    $board->undo();
    expect($titles())->toBe(['First', 'Middle', 'Last']);
})->with(['today', 'inbox', 'this-week', 'someday']);

test('inserting beside Maybe inherits that section and cannot reorder across the boundary', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $list = $board->planning(PlanningDestination::Today);
    $shell = new TaskShell($user);
    $shell->run(['--maybe', 'Later']);
    $shell->run(['--today', 'Now']);
    $board->insert($list, $board->rows($list), 1, true, 'Optional');
    expect($board->rows($list)->pluck('title')->all())->toBe(['Now', 'Optional', 'Later']);
    expect($shell->run(['maybe']))->toHaveCount(2);
    expect(fn () => $board->reorder($list, $board->rows($list), 0, 1))->toThrow(InvalidTaskMoveException::class);
});
