<?php

use App\Console\Terminal\Renderer;
use App\Console\Terminal\TaskBrowser;
use App\Console\Terminal\TaskShell;
use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Prompts\Terminal;

function inspectWithKeys(User $user, Task $parent, array $keys): string
{
    $renderer = new Renderer(new class extends Terminal
    {
        public function cols(): int
        {
            return 50;
        }

        public function lines(): int
        {
            return 18;
        }
    });
    $browser = new TaskBrowser($renderer, function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, new TaskShell($user));
    ob_start();
    try {
        $browser->inspect($parent->fresh());
    } finally {
        $screen = ob_get_clean();
    }

    return $screen;
}

test('inspector toggles the selected child twice without completing its parent or sibling', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent']);
    $shell = new TaskShell($user);
    $first = $shell->addSubtask($parent->fresh(), 'First');
    $second = $shell->addSubtask($parent->fresh(), 'Second');
    $screen = inspectWithKeys($user, $parent, ["\033[B", 'x', 'x', 'q']);
    expect($screen)->toContain('Subtasks · 1/2', '[x] Second')->not->toContain('[x] First');
    expect($second->fresh()->isComplete())->toBeFalse();
    expect($parent->fresh()->isComplete())->toBeFalse();
    expect($first->fresh()->isComplete())->toBeFalse();
});

test('wrapped rows target the correct subtask and checklist text in notes cannot toggle it', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent', 'notes' => '[ ] Decoy']);
    $child = (new TaskShell($user))->addSubtask($parent->fresh(), str_repeat('a', 55));
    inspectWithKeys($user, $parent, ['j', 'x', 'j', 'j', 'j', 'j', 'j', 'x', 'q']);
    expect($child->fresh()->isComplete())->toBeTrue();
    expect($parent->fresh()->isComplete())->toBeFalse();
});

test('nested inspector returns to the selected child and keeps progress independent', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent']);
    $shell = new TaskShell($user);
    $shell->addSubtask($parent->fresh(), 'First');
    $child = $shell->addSubtask($parent->fresh(), 'Second');
    $nested = $shell->addSubtask($child->fresh(), 'Nested');
    $screen = inspectWithKeys($user, $parent, ['j', "\r", 'x', 'q', 'x', 'q']);
    expect($screen)->toContain('[x] Nested', '[x] Second')->not->toContain('[x] First');
    expect($nested->fresh()->isComplete())->toBeTrue();
    expect($child->fresh()->isComplete())->toBeTrue();
    expect($parent->fresh()->isComplete())->toBeFalse();
});

test('subtask writes check the owner, parent, title and latest completion state', function () {
    $user = User::factory()->create();
    $inbox = $user->inbox();
    $parent = $inbox->tasks()->create(['title' => 'Parent'])->refresh();
    $other = $inbox->tasks()->create(['title' => 'Other'])->refresh();
    $shell = new TaskShell($user);
    $child = $shell->addSubtask($parent, 'Child')->refresh();
    expect(fn () => $shell->toggleSubtask($other, $child))->toThrow(TaskUnavailableException::class);
    expect(fn () => (new TaskShell(User::factory()->create()))->toggleSubtask($parent, $child))->toThrow(TaskUnavailableException::class);
    expect(fn () => $shell->renameSubtask($parent, $child, ' '))->toThrow(ValidationException::class);
    $shell->toggleSubtask($parent, $child);
    expect(fn () => $shell->toggleSubtask($parent, $child))->toThrow(TaskChangedException::class);
    $shell->renameSubtask($parent, $child->fresh(), 'Updated');
    expect($child->fresh()->title)->toBe('Updated');
    expect($child->fresh()->isComplete())->toBeTrue();
});

test('adding and renaming from the inspector keeps the new child selected', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent', 'notes' => '[ ] Decoy'])->refresh();
    $shell = new TaskShell($user);
    $first = $shell->addSubtask($parent, 'Keep');
    $renderer = Mockery::mock(Renderer::class, [new Terminal])->makePartial();
    $renderer->shouldNotReceive('ask')->with('New subtask');
    $renderer->shouldReceive('ask')->with('New title')->once()->andReturn('Final');
    $keys = str_split("aoDraft\033exq");
    $browser = new TaskBrowser($renderer, function () use (&$keys) {
        return array_shift($keys) ?? 'q';
    }, $shell);
    ob_start();
    try {
        $browser->inspect($parent);
    } finally {
        $screen = ob_get_clean();
    }
    expect($screen)->toContain('x Reopen', '[x] Final');
    expect($first->fresh()->isComplete())->toBeFalse();
    expect($parent->subtasks()->whereNotNull('completed_at')->sole()->title)->toBe('Final');
    expect($parent->fresh()->isComplete())->toBeFalse();
});

test('continuous entry inserts above and below, skips blank lines and preserves IDs through reordering', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Research']);
    $parent = $project->tasks()->create(['title' => 'Parent'])->refresh();
    $existing = (new TaskShell($user))->addSubtask($parent, 'Keep');
    $existing->update(['notes' => 'Private note', 'remind_on' => '2030-01-03']);
    inspectWithKeys($user, $parent, str_split("OFirst\r\rSecond\033oCafé\r\033JKq"));
    $children = $parent->subtasks()->get();
    expect($children->pluck('title')->all())->toBe(['First', 'Second', 'Café', 'Keep']);
    expect($children->pluck('project_id')->unique()->all())->toBe([$project->id]);
    expect($children->last()->id)->toBe($existing->id);
    expect($existing->fresh()->notes)->toBe('Private note');
    expect($existing->fresh()->remind_on)->toBe('2030-01-03');
});

test('insert mode edits existing titles and discards only the uncommitted line on control c', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent']);
    inspectWithKeys($user, $parent, str_split("oone\rdiscard\x03iStep \033A!\x7f.\rStep two\033q"));
    expect($parent->subtasks()->pluck('title')->all())->toBe(['Step one.', 'Step two']);
});

test('undo reverses dismissal, completion, rename, move and insertion in order', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent'])->refresh();
    $shell = new TaskShell($user);
    $first = $shell->addSubtask($parent, 'One');
    $second = $shell->addSubtask($parent, 'Two');
    $screen = inspectWithKeys($user, $parent, str_split("oNew\033JA!\033xdd uuuuuq"));
    expect($screen)->toContain('Dismissed', '[x] New!', 'Undone.');
    expect($parent->subtasks()->pluck('id')->all())->toBe([$first->id, $second->id]);
    expect($parent->subtasks()->pluck('title')->all())->toBe(['One', 'Two']);
});

test('dismissing a nested task needs confirmation and undo restores its exact descendants', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent'])->refresh();
    $shell = new TaskShell($user);
    $child = $shell->addSubtask($parent, 'Child')->refresh();
    $nested = $shell->addSubtask($child, 'Nested');
    $edits = $shell->subtaskEdits($parent);
    expect(fn () => $edits->dismiss($child, false))->toThrow(TaskChangedException::class);
    $edits->dismiss($child, true);
    expect($parent->subtasks()->exists())->toBeFalse();
    expect($nested->fresh()->trashed())->toBeTrue();
    expect($edits->undo())->toBe($child->id);
    expect($nested->fresh()->trashed())->toBeFalse();
    expect($parent->subtasks()->sole()->id)->toBe($child->id);
});

test('undo refuses to overwrite a concurrent change or remove a new descendant', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent'])->refresh();
    $shell = new TaskShell($user);
    $edits = $shell->subtaskEdits($parent);
    $child = $edits->insert('Draft', null);
    $shell->addSubtask($child->fresh(), 'Nested');
    expect(fn () => $edits->undo())->toThrow(TaskChangedException::class);
    $edits->rename($child->fresh(), 'Final');
    $child->fresh()->update(['title' => 'Other session']);
    expect(fn () => $edits->undo())->toThrow(TaskChangedException::class);
    expect($parent->subtasks()->sole()->title)->toBe('Other session');
});

test('ctrl o and ctrl i retrace nested inspectors and preserve the parent selection', function () {
    $user = User::factory()->create();
    $parent = $user->inbox()->tasks()->create(['title' => 'Parent']);
    $shell = new TaskShell($user);
    $shell->addSubtask($parent->fresh(), 'First');
    $child = $shell->addSubtask($parent->fresh(), 'Second');
    $nested = $shell->addSubtask($child->fresh(), 'Nested');
    inspectWithKeys($user, $parent, ['j', "\r", "\x0f", "\x09", 'x', "\x0f", 'x', 'q']);
    expect($nested->fresh()->isComplete())->toBeTrue();
    expect($child->fresh()->isComplete())->toBeTrue();
});
