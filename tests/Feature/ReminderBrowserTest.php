<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\NoteEditor;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBoard;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskShell;
use App\Enums\PlanningDestination;
use App\Models\User;
use Laravel\Prompts\Terminal;

test('reminders group open tasks by Amsterdam date and match the shell lists', function () {
    $this->travelTo(now('UTC')->setDate(2026, 12, 30)->setTime(23, 30));
    $user = User::factory()->create();
    $list = $user->inbox();
    foreach (['Later' => '2027-01-02', 'Late' => '2026-12-30', 'Due' => '2026-12-31', 'Also later' => '2027-01-02'] as $title => $date) {
        $list->tasks()->create(['title' => $title, 'remind_on' => $date]);
    }
    $list->tasks()->create(['title' => 'Finished', 'completed_at' => now(), 'remind_on' => '2026-12-29']);
    $list->tasks()->create(['title' => 'Unscheduled']);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Private', 'remind_on' => '2026-12-31']);
    $shell = new TaskShell($user);
    expect($shell->reminders()->pluck('title')->all())->toBe(['Late', 'Due', 'Later', 'Also later']);
    expect($shell->run(['reminders']))->toBe([...$shell->run(['due']), ...$shell->run(['scheduled'])]);
    expect($shell->run(['due']))->toHaveCount(2);
    expect($shell->run(['scheduled']))->toHaveCount(2);
    $browser = new TaskBrowser(new Renderer(new Terminal), fn () => 'q', $shell);
    ob_start();
    try {
        $browser->reminders(new NoteEditor(new TaskBoard($user), new Renderer(new Terminal)));
    } finally {
        $screen = ob_get_clean();
    }
    expect($screen)->toContain('Overdue · 2026-12-30', 'Today', '2027-01-02')->not->toContain('Private', 'Finished', 'Unscheduled');
    expect(substr_count($screen, '2027-01-02'))->toBe(1);
});

test('refresh reloads reminders and opens the same task after a new earlier reminder arrives', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $list->tasks()->create(['title' => 'Original', 'remind_on' => '2027-02-01']);
    $keys = ['R', "\r", 'q', 'q'];
    $browser = new TaskBrowser(new Renderer(new Terminal), function () use (&$keys, $list) {
        $key = array_shift($keys) ?? 'q';
        if ($key === 'R') {
            $list->tasks()->create(['title' => 'Earlier', 'remind_on' => '2027-01-02']);
        }

        return $key;
    }, new TaskShell($user));
    ob_start();
    try {
        $browser->reminders(new NoteEditor(new TaskBoard($user), new Renderer(new Terminal)));
    } finally {
        $screen = ob_get_clean();
    }
    expect($screen)->toContain('Earlier', 'Inspector');
    expect(explode("\033[2J", explode('Inspector', $screen)[1])[0])->toContain('Original')->not->toContain('Earlier');
});

test('AI, reminders and refresh are available from every main view', function () {
    foreach ([[false, false], [false, true], [true, false]] as [$ideas,$projects]) {
        $commands = KeyBindings::commands($ideas, $projects, false);
        expect($commands['ga'])->toBe('AI entry');
        expect($commands['gr'])->toBe('Open reminders');
        expect($commands['R'])->toBe('Refresh');
    }
});

test('notes open for the selected reminder and the inspector reloads its edited body', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $list->tasks()->create(['title' => 'First', 'remind_on' => '2027-01-01']);
    $second = $list->tasks()->create(['title' => 'Second', 'remind_on' => '2027-01-02']);
    $editor = Mockery::mock(NoteEditor::class);
    $editor->shouldReceive('edit')->once()->withArgs(fn ($task) => $task->is($second))->andReturnUsing(function ($task) use ($user) {
        (new TaskBoard($user))->saveNote($task, 0, 'New reminder note');

        return 'Note saved.';
    });
    $keys = ['j', 'n', "\r", 'q', 'q'];
    $browser = new TaskBrowser(new Renderer(new Terminal), function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, new TaskShell($user));
    ob_start();
    try {
        $browser->reminders($editor);
    } finally {
        $screen = ob_get_clean();
    }
    expect($screen)->toContain('n Notes', 'Note saved.', 'Inspector', 'New reminder note');
});

test('future reminders show when they enter Today until midnight in Amsterdam', function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 28)->setTime(22, 59, 59));
    $user = User::factory()->create();
    $list = $user->planningList(PlanningDestination::Today);
    $task = $list->tasks()->create(['title' => 'Review backups', 'remind_on' => '2027-01-29']);
    $board = new TaskBoard($user);
    expect($board->rows($list))->toBeEmpty();
    expect(TaskBrowser::details($task))->toContain('Appears in Today on Fri 29 Jan 2027')->not->toContain('List · Today');
    $this->travel(1)->second();
    expect($board->rows($list)->sole()->id)->toBe($task->id);
    expect(TaskBrowser::details($task))->toContain('List · Today')->not->toContain('Appears in');
});
