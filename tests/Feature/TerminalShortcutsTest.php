<?php

use App\Console\Terminal\NoteEditor;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskLineInput;
use App\Console\Terminal\TaskShell;
use App\Enums\PlanningDestination;
use App\Exceptions\TaskChangedException;
use App\Models\Task;
use App\Models\User;
use Laravel\Prompts\Terminal;
use Symfony\Component\Process\Process;

test('a yanked task pastes beside the cursor without reminders or subtasks and undo removes only the paste', function (bool $above, array $expected) {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $board->createProject('Essays');
    $source = $user->inbox()->tasks()->create(['title' => 'Draft', 'notes' => 'Outline', 'remind_on' => Task::today()])->refresh();
    $board->addSubtask($source, 'Child');
    $board->link($source->fresh(), $project->id);
    $board->yank($source->fresh());
    $today = $board->planning(PlanningDestination::Today);
    foreach (['One', 'Two'] as $title) {
        $board->insert($today, $board->rows($today), $board->rows($today)->count() - 1, false, $title);
    }

    $copy = $board->put($today, $board->rows($today), 0, $above);

    expect($board->rows($today)->pluck('title')->all())->toBe($expected)
        ->and($copy->noteEntries())->toBe($source->noteEntries())
        ->and($copy->project_id)->toBe($project->id)
        ->and($copy->remind_on)->toBeNull()
        ->and($copy->subtasks()->count())->toBe(0);
    $board->undo();
    expect($copy->fresh()->trashed())->toBeTrue()
        ->and($board->rows($today)->pluck('title')->all())->toBe(['One', 'Two'])
        ->and($source->fresh()->subtasks()->count())->toBe(1);
})->with(['p' => [false, ['One', 'Draft', 'Two']], 'P' => [true, ['Draft', 'One', 'Two']]]);

test('pasting without a yanked task creates nothing', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    expect($board->put($user->inbox(), collect(), 0, false))->toBeNull()
        ->and($user->tasks()->count())->toBe(0);
});

test('undo refuses a concurrently edited paste', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $inbox = $user->inbox();
    $board->add($inbox, 'Task');
    $board->yank($board->rows($inbox)->first());
    $copy = $board->put($inbox, $board->rows($inbox), 0, false);
    $copy->fresh()->update(['title' => 'Changed']);
    expect(fn () => $board->undo())->toThrow(TaskChangedException::class);
    expect($copy->fresh()->title)->toBe('Changed');
});

test('titles are edited in place from either end or replaced in every task list', function (string $key, string $title) {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    foreach ([$user->inbox(), $board->createProject('Essays')] as $list) {
        $task = $board->insert($list, collect(), 0, false, 'Draft');
        $keys = str_split("New\033");
        $input = new TaskLineInput(new Renderer(new Terminal), function () use (&$keys) {
            return array_shift($keys) ?? false;
        });
        ob_start();
        try {
            $input->editList($board, $list, $board->rows($list), 0, $key);
        } finally {
            ob_end_clean();
        }
        expect($board->rows($list)->sole()->title)->toBe($title)
            ->and($board->rows($list)->sole()->id)->toBe($task->id);
    }
})->with([['i', 'NewDraft'], ['a', 'DraftNew'], ['cc', 'New']]);

test('reminders accept tomorrow and cancel blank answers', function (string $answer) {
    $user = User::factory()->create();
    $task = $user->inbox()->tasks()->create(['title' => 'Draft', 'remind_on' => Task::today()]);
    $renderer = Mockery::mock(Renderer::class, [new Terminal])->makePartial();
    $renderer->shouldReceive('ask')->once()->andReturn($answer);
    $keys = ['s', 'q'];
    $browser = new TaskBrowser($renderer, function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, new TaskShell($user));
    ob_start();
    try {
        $browser->reminders(new NoteEditor(new TaskBoard($user), $renderer));
    } finally {
        $screen = ob_get_clean();
    }
    expect($task->fresh()->remind_on)->toBe($answer === 't' ? now(Task::TIMEZONE)->addDay()->toDateString() : Task::today());
    expect($screen)->toContain($answer === 't' ? 'Reminder moved' : 'Reschedule cancelled');
})->with(['t', '']);

test('agenda and morning render local calendar data without terminal controls', function () {
    $calendar = new Process([PHP_BINARY, base_path('bin/todo-calendar.php')]);
    $calendar->setInput(json_encode(['events' => [
        ['all_day' => true, 'title' => 'Holiday'],
        ['all_day' => false, 'start' => '2027-01-08T13:15:00+02:00', 'end' => '2027-01-08T14:00:00+02:00',
            'title' => "Lunch\nBreak", 'location' => 'Cafe'],
    ]]));
    $calendar->mustRun();
    expect($calendar->getOutput())->toBe("All day  Holiday\n13:15–14:00  Lunch Break · Cafe\n");

    $calendar->setInput('{"events":[{"title":"Partial"}]}');
    $calendar->run();
    expect($calendar->isSuccessful())->toBeFalse()->and($calendar->getOutput())->toBe('');
});

test('ten-row jumps clamp to the last reminder', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    foreach (range(1, 12) as $number) {
        $list->tasks()->create(['title' => "Reminder $number", 'remind_on' => Task::today()]);
    }
    $keys = [']', ']', "\r", 'q', 'q'];
    $renderer = new Renderer(new Terminal);
    $browser = new TaskBrowser($renderer, function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, new TaskShell($user));
    ob_start();
    try {
        $browser->reminders(new NoteEditor(new TaskBoard($user), $renderer));
    } finally {
        $screen = ob_get_clean();
    }
    expect(explode("\033[2J", explode('Inspector', $screen)[1])[0])->toContain('Reminder 12');
});
