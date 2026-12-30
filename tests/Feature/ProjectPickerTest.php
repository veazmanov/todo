<?php

use App\Console\Terminal\IdeaBoard;
use App\Console\Terminal\ProjectPicker;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Enums\PlanningDestination;
use App\Models\User;
use Laravel\Prompts\Terminal;

beforeEach(function () {
    ob_start();
});

afterEach(function () {
    ob_end_clean();
});

function projectPickerFor(TaskBoard $board, string $input): ProjectPicker
{
    $keys = str_split($input);

    return new ProjectPicker(new Renderer(new Terminal), function () use (&$keys) {
        return array_shift($keys) ?? false;
    }, $board);
}

test('go to opens matches, cancels cleanly and creates only on selection', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $board->createProject('Essays');
    expect(projectPickerFor($board, "ess\r")->go()->id)->toBe($project->id);
    expect(projectPickerFor($board, "Garden\033")->go())->toBeNull();
    expect(projectPickerFor($board, "Ess\t\r")->go()->name)->toBe('Ess');
    expect($user->openProjects()->orderBy('position')->pluck('name')->all())->toBe(['Essays', 'Ess']);
});

test('the picker creates and links a project to an idea', function () {
    $user = User::factory()->create();
    $ideas = new IdeaBoard($user);
    $idea = $ideas->add('Book');
    $picker = projectPickerFor(new TaskBoard($user), "Reading\r");
    expect($picker->choose($idea, $ideas->projects(), $ideas->link(...)))->toBe('Created and linked to Reading');
    expect($idea->fresh()->project->name)->toBe('Reading');
});

test('a failed link rolls back creation', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $task = $user->inbox()->tasks()->create(['title' => 'Draft']);
    $picker = projectPickerFor($board, "Writing\r");
    expect(fn () => $picker->choose($task, $board->projects(), fn () => throw new RuntimeException('Link failed')))->toThrow(RuntimeException::class, 'Link failed');
    expect($user->openProjects()->count())->toBe(0);
});

test('list search accepts navigation letters as the first character and preserves scheduling', function (string $name) {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $board->createProject($name);
    $today = $board->planning(PlanningDestination::Today);
    $task = $today->tasks()->create(['title' => 'Draft'])->refresh();
    $picker = projectPickerFor($board, $name[0]."\r");
    expect($picker->choose($task, $board->projects(), $board->link(...)))->toBe("Linked to $name");
    expect($task->fresh()->project_id)->toBe($project->id);
    expect($task->fresh()->todo_list_id)->toBe($today->id);
})->with(['journal', 'kitchen', 'quotes']);
