<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\NoteEditor;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskShell;
use App\Exceptions\TaskChangedException;
use App\Models\Task;
use App\Models\User;
use Laravel\Prompts\Terminal;

test('board copies title and notes without reminders and undoes only the copy', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $source = $user->inbox()->tasks()->create(['title' => 'Draft', 'notes' => 'Outline', 'remind_on' => Task::today()])->refresh();
    $board->addSubtask($source, 'Child');
    $copy = $board->duplicate($source->fresh());
    expect($copy->title)->toBe('Draft')
        ->and($copy->noteEntries())->toBe($source->noteEntries())
        ->and($copy->remind_on)->toBeNull()
        ->and($copy->subtasks()->count())->toBe(0)
        ->and(KeyBindings::commands(false, false, true))->toHaveKey('c');
    $board->undo();
    expect($copy->fresh()->trashed())->toBeTrue()->and($source->fresh()->subtasks()->count())->toBe(1);
});

test('undo refuses a concurrently edited copy', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $board->add($user->inbox(), 'Task');
    $copy = $board->duplicate($board->rows($user->inbox())->first());
    $copy->fresh()->update(['title' => 'Changed']);
    expect(fn () => $board->undo())->toThrow(TaskChangedException::class);
    expect($copy->fresh()->title)->toBe('Changed');
});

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
    $calendar = new Symfony\Component\Process\Process([PHP_BINARY, base_path('bin/todo-calendar.php')]);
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
