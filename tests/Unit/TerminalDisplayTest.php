<?php

use App\Console\Terminal\KeyBindings;
use App\Console\Terminal\Renderer;
use App\Enums\PlanningDestination;
use Laravel\Prompts\Terminal;

test('navigation and move shortcuts remain distinct and show the selected task context', function () {
    expect(array_intersect_key(KeyBindings::VIEWS, KeyBindings::MOVES))->toBeEmpty()
        ->and(KeyBindings::VIEWS['s'])->toBe(PlanningDestination::Someday)
        ->and(KeyBindings::MOVES['S'])->toBe(PlanningDestination::Someday)
        ->and(KeyBindings::VIEWS['w'])->toBe(PlanningDestination::ThisWeek)
        ->and(KeyBindings::MOVES['W'])->toBe(PlanningDestination::ThisWeek)
        ->and(KeyBindings::navigation())->toContain('w This Week', 'p Projects', 'q Quit')
        ->and(KeyBindings::moves(false))->toContain('W This Week', 'I Inbox', 'm If time permits', 'S Someday/Maybe')
        ->and(KeyBindings::moves(true))->toContain('I Not planned')
        ->and(KeyBindings::actions(true))->toContain('Enter Open project')->not->toContain('x Complete')
        ->and(KeyBindings::actions(false))->toContain('j/k Select', 'n Notes', 'l Link', 'x Complete', 'D Dismiss', 'u Undo');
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
