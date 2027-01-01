<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\PageHistory;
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
        ->and(KeyBindings::VIEWS['gs'])->toBe(PlanningDestination::Someday)
        ->and(KeyBindings::VIEWS['gw'])->toBe(PlanningDestination::ThisWeek)
        ->and($commands['si'])->toContain('Inbox')
        ->and(KeyBindings::commands(false, false, true, false, true)['si'])->toContain('Not planned')
        ->and($commands)->toHaveKeys(['l', 'st', 'sw', 'sm', 'ss', 'x', 'n', 'dd', 'yy', 'p', 'P', 'cc', 'u'])
        ->and(KeyBindings::commands(false, true, true))->not->toHaveKeys(['st', 'x', 'l']);
});

test('terminal input aliases preserve both enter keys and clean exits', function () {
    foreach (["\r", "\n"] as $key) {
        expect(KeyBindings::normalize($key))->toBe(KeyBindings::OPEN);
    }
    foreach (["\x03", false, 'q'] as $key) {
        expect(KeyBindings::normalize($key))->toBe(KeyBindings::QUIT);
    }
});

test('two-key commands wait for their second key and escape cancels them', function () {
    $keys = str_split("ddyyccgggtjGg\033");
    $read = function () use (&$keys) {
        return array_shift($keys) ?? false;
    };
    foreach (['dd', 'yy', 'cc', 'gg', 'gt', 'j', 'G'] as $expected) {
        expect(KeyBindings::read($read))->toBe($expected);
    }
    $cancelled = KeyBindings::read($read);
    expect(KeyBindings::VIEWS)->not->toHaveKey($cancelled);
    expect(KeyBindings::moves($cancelled))->toBeFalse();
    expect(KeyBindings::read($read))->toBe(KeyBindings::QUIT);
});

test('vim movements stay inside the list', function (string $input, int $cursor, int $expected) {
    $keys = str_split($input);
    $key = KeyBindings::read(function () use (&$keys) {
        return array_shift($keys);
    });
    expect(KeyBindings::move($key, $cursor, 25))->toBe($expected);
    expect(KeyBindings::move($key, 0, 0))->toBe(0);
})->with([['gg', 12, 0], ['G', 3, 24], ["\x04", 3, 13], ["\x04", 20, 24], ["\x15", 13, 3], ["\x15", 4, 0]]);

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
    expect($lines[9])->toContain('o Add task', '? Help');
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
    $screen = $renderer->screen('Today', collect(range(1, 30)), 29, '', ['o' => 'Add task', 's' => 'Schedule', 'g' => 'Go to', '?' => 'Help'], '', fn ($id) => $id.str_repeat('字', 30), section: 'today');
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

test('navigation shows the exact case of each shortcut beside its label', function () {
    $tabs = (new TerminalFrame(80))->tabs('ideas');
    preg_match_all('/\x1b\[1;4;[0-9;]+m(.)/u', $tabs, $matches);
    expect($matches[1])->toBe(['t', 'i', 'w', 'p', 's', 'd', 'r']);
    expect(KeyBindings::VIEWS['gd'])->toBe('ideas');
    expect(KeyBindings::VIEWS['gi'])->toBe(PlanningDestination::Inbox);
});

test('reminders and help remain visible on populated boards at different terminal sizes', function (int $width) {
    $terminal = new class extends Terminal
    {
        public int $width;

        public function lines(): int
        {
            return 10;
        }

        public function cols(): int
        {
            return $this->width;
        }
    };
    $terminal->width = $width;
    $list = new TodoList(['name' => 'This Week', 'system_key' => 'this-week']);
    $task = (new Task(['title' => 'Write']))->setRelation('project', null);
    $screen = (new Renderer($terminal))->render($list, collect([$task, $task]), 0, '');
    $plain = preg_replace('/\x1b\[[?;0-9]*[A-Za-z]/', '', $screen);
    expect($plain)->toContain('r Reminders', '? Help');
    if ($width >= 78) {
        expect($plain)->toContain('i Inbox', 's Someday', 'd Ideas', '• w Week');
    }
    foreach (explode("\r\n", $plain) as $line) {
        expect(mb_strwidth($line))->toBeLessThan($width);
    }
})->with([40, 77, 78, 80, 84, 92]);

test('help pages are reachable from an empty list and wrap back to the current view', function () {
    $keys = ["\t", ']', '[', "\033[Z", 'q'];
    $browser = new TaskBrowser(new Renderer(new Terminal), function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, new TaskShell(new User));
    ob_start();
    try {
        $browser->help(KeyBindings::commands(false, false, false));
    } finally {
        $screen = ob_get_clean();
    }
    expect($screen)->toContain('Open reminders', 'Refresh the current list', 'Navigation', 'Tasks', 'Inspect the selected task');
    expect(substr_count($screen, 'This view ·'))->toBe(2);
});

test('o creates tasks and a appends while projects and ideas add with a', function () {
    foreach ([true, false] as $planning) {
        $commands = KeyBindings::commands(false, false, true, planning: $planning);
        expect($commands)->toMatchArray(['o' => 'Add task', 'a' => 'Append to title']);
    }
    expect(KeyBindings::commands(false, true, false)['a'])->toBe('New project');
    expect(KeyBindings::commands(true, false, false)['a'])->toBe('Add idea');
});

test('project tags are only shown on planning pages', function () {
    $renderer = new Renderer(new Terminal);
    $project = new TodoList(['name' => 'essays']);
    $today = new TodoList(['name' => 'Today', 'system_key' => 'today']);
    $task = (new Task(['title' => 'Draft']))->setRelation('project', $project)->setRelation('list', $today);
    expect($renderer->render($project, collect([$task]), 0, ''))->toContain('Draft')->not->toContain('#essays');
    expect($renderer->render($today, collect([$task]), 0, ''))->toContain('#essays');
});

test('page history traverses both directions and drops forward pages on a new branch', function () {
    $history = new PageHistory;
    $history->visit(['Today', 4]);
    $history->visit(['Projects', 3]);
    expect($history->back(['essays', 1]))->toBe(['Projects', 3]);
    expect($history->back(['Projects', 3]))->toBe(['Today', 4]);
    expect($history->back(['Today', 4]))->toBeNull();
    expect($history->forward(['Today', 4]))->toBe(['Projects', 3]);
    $history->visit(['Projects', 3]);
    expect($history->forward(['Ideas', 0]))->toBeNull();
});
