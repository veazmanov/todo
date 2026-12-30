<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskShell;
use App\Console\Terminal\TerminalFrame;
use App\Enums\PlanningDestination;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Laravel\Prompts\Terminal;

test('navigation and move shortcuts remain distinct and show the selected task context', function () {
    $commands = KeyBindings::commands(false, false, true);
    expect(KeyBindings::VIEWS)->not->toHaveKey('s')
        ->and(KeyBindings::VIEWS['S'])->toBe(PlanningDestination::Someday)
        ->and(KeyBindings::VIEWS['w'])->toBe(PlanningDestination::ThisWeek)
        ->and($commands['si'])->toContain('Inbox')
        ->and(KeyBindings::commands(false, false, true, false, true)['si'])->toContain('Not planned')
        ->and($commands)->toHaveKeys(['l', 'st', 'sw', 'sm', 'ss', 'x', 'n', 'D', 'u'])
        ->and(KeyBindings::commands(false, true, true))->not->toHaveKeys(['st', 'x', 'l']);
});

test('terminal input aliases preserve both enter keys and clean exits', function () {
    foreach (["\r", "\n"] as $key) {
        expect(KeyBindings::normalize($key))->toBe(KeyBindings::OPEN);
    }
    foreach (["\x03", "\x04", false, 'q'] as $key) {
        expect(KeyBindings::normalize($key))->toBe(KeyBindings::QUIT);
    }
});

test('renderer limits display width and removes terminal controls from user text', function () {
    $renderer = new Renderer(new class extends Terminal
    {
        public function cols(): int
        {
            return 12;
        }
    });
    expect($renderer->clean("a\033[31m\nb"))->toBe('a [31m b')
        ->and($renderer->clean(str_repeat('字', 12)))->toBe('字字字字字…');
});

test('empty projects have a fixed contextual footer without unavailable actions', function () {
    $renderer = new Renderer(new class extends Terminal
    {
        public function lines(): int
        {
            return 10;
        }

        public function cols(): int
        {
            return 92;
        }
    });
    $screen = $renderer->render(new TodoList(['name' => 'Ibid']), collect(), 0, '');
    $plain = preg_replace('/\x1b\[[?;0-9]*[A-Za-z]/', '', $screen);
    expect($plain)->toContain('Projects / Ibid', 'No open tasks')->not->toContain('0/0', 'Complete', 'Schedule');
    $lines = explode("\r\n", $plain);
    expect($lines)->toHaveCount(10);
    expect($lines[9])->toContain('a Add task', '? Help');
});

test('compact views keep the selection and help visible without overflowing', function () {
    $renderer = new Renderer(new class extends Terminal
    {
        public function lines(): int
        {
            return 8;
        }

        public function cols(): int
        {
            return 40;
        }
    });
    $screen = $renderer->screen('Today', collect(range(1, 30)), 29, '', ['a' => 'Add task', 's' => 'Schedule', 'g' => 'Go to', '?' => 'Help'], '', fn ($id) => $id.str_repeat('字', 30), section: 'today');
    $plain = preg_replace('/\x1b\[[?;0-9]*[A-Za-z]/', '', $screen);
    expect($plain)->toContain('▎ 30', '? Help');
    foreach (explode("\r\n", $plain) as $line) {
        expect(mb_strwidth($line))->toBeLessThan(40);
    }
});

test('schedule consumes exactly one more key and can cancel', function (string $key, ?PlanningDestination $expected) {
    $browser = new TaskBrowser(
        new Renderer(new Terminal),
        fn () => $key,
        new TaskShell(new User)
    );
    ob_start();
    try {
        $choice = $browser->schedule(new Task(['title' => 'Draft']));
    } finally {
        $menu = ob_get_clean();
    }
    expect($menu)->toContain('Maybe', 'Someday', 'Esc Cancel');
    expect(KeyBindings::MOVES[$choice ?? ''] ?? null)->toBe($expected);
})->with([
    ['t', PlanningDestination::Today],
    ['w', PlanningDestination::ThisWeek],
    ['m', PlanningDestination::Maybe],
    ['s', PlanningDestination::Someday],
    ['i', PlanningDestination::Inbox],
    ["\033", null],
    ['x', null],
]);

test('long task titles leave room for the project label and progress on narrow screens', function () {
    $frame = new TerminalFrame(38);
    $line = $frame->row(str_repeat('字', 40), true, '1/3', project: 'hpsII');
    $plain = preg_replace('/\x1b\[[0-9;]*m/', '', $line);
    expect($plain)->toContain('…  #hpsII', '1/3');
    expect(mb_strwidth($plain))->toBe(38);
});

test('navigation underlines the real shortcut letters including the d inside Ideas', function () {
    $tabs = (new TerminalFrame(80))->tabs('ideas');
    preg_match_all('/\x1b\[1;4;[0-9;]+m(.)/u', $tabs, $matches);
    expect($matches[1])->toBe(['T', 'I', 'W', 'P', 'S', 'd']);
    expect(KeyBindings::VIEWS['d'])->toBe('ideas');
    expect(KeyBindings::VIEWS['i'])->toBe(PlanningDestination::Inbox);
});
