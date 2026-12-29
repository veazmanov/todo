<?php

use App\Console\Terminal\TaskBoard;
use App\Enums\PlanningDestination;
use App\Exceptions\InvalidTaskMoveException;
use App\Exceptions\TaskChangedException;
use App\Exceptions\TaskUnavailableException;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

test('terminal access requires the configured login', function () {
    config(['todo.login' => 'different-login', 'todo.user_id' => User::factory()->create()->id]);
    $this->artisan('todo')->assertFailed();
});

test('terminal planning and projects share tasks and preserve notes', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $user->todoLists()->create(['name' => 'Writing']);
    $board->add($project, 'Draft');
    expect($board->rows(null)->sole()->open_project_tasks_count)->toBe(1);
    $task = $board->rows($project)->sole();
    expect($task->project_id)->toBe($project->id);
    $task->moveTo($board->planning(PlanningDestination::Today), $project);
    $task->update(['note_entries' => [['title' => 'One', 'body' => 'Keep'], ['title' => 'Two', 'body' => 'Old']]]);
    $board->saveNote($board->rows($project)->sole(), 1, 'New');
    expect(array_column($task->refresh()->noteEntries(), 'body'))->toBe(['Keep', 'New']);
    $board->rename($board->rows($board->planning(PlanningDestination::Today))->sole(), 'Revised');
    expect($task->refresh()->title)->toBe('Revised');
    $task->update(['blocked' => true, 'blocked_reason' => 'Review']);
    $board->complete($board->rows($project)->sole());
    expect($task->refresh()->isComplete())->toBeTrue()
        ->and($task->blocked)->toBeFalse()
        ->and($board->rows($project))->toBeEmpty();
});

test('terminal rejects stale edits and foreign tasks and lists', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $other = User::factory()->create()->inbox();
    $foreign = $other->tasks()->create(['title' => 'Private']);
    expect(fn () => $board->complete($foreign))->toThrow(TaskUnavailableException::class);
    expect(fn () => $board->add($other, 'No'))->toThrow(ModelNotFoundException::class);
    expect(fn () => $board->rows($other))->toThrow(ModelNotFoundException::class);
    $inbox = $user->inbox();
    $board->add($inbox, 'Original');
    $task = $board->rows($inbox)->sole();
    $task->fresh()->update(['title' => 'Web']);
    expect(fn () => $board->rename($task, 'Terminal'))->toThrow(TaskChangedException::class);
    expect($task->refresh()->title)->toBe('Web');
});

test('terminal moves keep project subtrees together and distinguish Maybe from Today', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $user->todoLists()->create(['name' => 'Writing']);
    $board->add($project, 'Draft');
    $task = $board->rows($project)->sole();
    $child = $project->tasks()->create(['title' => 'Outline', 'parent_id' => $task->id]);

    foreach (['maybe', 'today', 'maybe', 'someday', 'this-week', 'inbox'] as $key) {
        $board->move($task, PlanningDestination::from($key));
        $target = $key === 'inbox' ? $project : $board->planning(PlanningDestination::from($key));
        $task = $board->rows($target)->sole();
        expect($task->todo_list_id)->toBe($target->id)
            ->and($task->project_id)->toBe($project->id)
            ->and($task->maybe_on)->toBe($key === 'maybe' ? Task::today() : null)
            ->and($child->refresh()->todo_list_id)->toBe($target->id)
            ->and($child->parent_id)->toBe($task->id);
    }
});

test('terminal moves standalone tasks to inbox and rejects foreign moves', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $task = $user->planningList(PlanningDestination::ThisWeek)->tasks()->create(['title' => 'Read']);
    $other = new TaskBoard(User::factory()->create());
    expect(fn () => $other->move($task, PlanningDestination::Today))->toThrow(TaskUnavailableException::class);
    $board->move($task->refresh(), PlanningDestination::Inbox);
    expect($board->rows($user->inbox())->sole()->id)->toBe($task->id);
});

test('web and terminal edits preserve the same task across planning, notes and completion', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $inbox = $user->inbox();
    $board->add($inbox, 'Draft');
    $task = $board->rows($inbox)->sole();

    $this->actingAs($user)->patchJson(route('tasks.plan', $task), ['destination' => 'maybe'])->assertUnprocessable();
    $board->move($task, PlanningDestination::Maybe);
    $this->get('/today')->assertSee('Draft');
    $this->patch(route('tasks.plan', $task), ['destination' => 'today'])->assertSessionHas('moved_to', 'For sure');

    $today = $user->planningList(PlanningDestination::Today);
    $shown = $board->rows($today)->sole();
    expect($shown->maybe_on)->toBeNull();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Outline', 'notes' => 'From web'])->assertOk();
    expect(fn () => $board->saveNote($shown, 0, 'Stale'))->toThrow(TaskChangedException::class, 'Task changed');
    $current = $board->rows($today)->sole();
    expect($current->noteEntries()[0]['body'])->toBe('From web');
    $board->saveNote($current, 0, 'From terminal');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Final'])->assertOk();
    $ready = $board->rows($today)->sole();
    expect($ready->notes)->toBeNull()
        ->and($ready->noteEntries()[0]['body'])->toBe('From terminal');
    $board->complete($ready);
    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    expect($board->rows($today)->sole()->title)->toBe('Final');
});

test('planning distinguishes a changed task, a missing task and an invalid subtask move', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $inbox = $user->inbox();
    $task = $inbox->tasks()->create(['title' => 'Draft']);
    $child = $inbox->tasks()->create(['title' => 'Outline', 'parent_id' => $task->id]);
    $shown = $board->rows($inbox)->sole();
    $task->update(['title' => 'Changed on web']);

    expect(fn () => $board->move($shown, PlanningDestination::Today))->toThrow(TaskChangedException::class);
    expect(fn () => $board->move($child->fresh(), PlanningDestination::ThisWeek))->toThrow(InvalidTaskMoveException::class);
    $task->update(['completed_at' => now()]);
    expect(fn () => $board->move($shown, PlanningDestination::Inbox))->toThrow(TaskUnavailableException::class);
    expect($user->todoLists()->count())->toBe(1);
});

test('Maybe always resolves to Today and never creates another list', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $maybe = $board->planning(PlanningDestination::Maybe);
    expect($maybe->isToday())->toBeTrue()
        ->and($maybe->id)->toBe($board->planning(PlanningDestination::Today)->id)
        ->and($user->todoLists()->count())->toBe(1);
});

test('terminal undo restores only the dismissed subtree even within the same second', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $list = $user->inbox();
    $board->add($list, 'Pack');
    $parent = $board->rows($list)->sole();
    $old = $list->tasks()->create(['title' => 'Old', 'parent_id' => $parent->id]);
    $old->dismiss();
    $child = $list->tasks()->create(['title' => 'Clothes', 'parent_id' => $parent->id]);
    $leaf = $list->tasks()->create(['title' => 'Socks', 'parent_id' => $child->id]);
    expect(fn () => $board->dismiss($parent))->toThrow(TaskChangedException::class);
    $board->dismiss($board->rows($list)->sole(), confirmed: true);
    expect($board->rows($list))->toBeEmpty()
        ->and($list->completedTasks()->count())->toBe(0)
        ->and($leaf->refresh()->trashed())->toBeTrue()
        ->and($board->undo()->id)->toBe($parent->id)
        ->and($board->undo())->toBeNull()
        ->and($old->refresh()->trashed())->toBeTrue()
        ->and($list->tasks()->count())->toBe(3);
});

test('terminal undo is session scoped and restores only the latest action with its planning state', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $list = $user->planningList(PlanningDestination::Today);
    $board->add($list, 'Moot');
    $board->dismiss($board->rows($list)->sole());
    $task = $list->tasks()->create(['title' => 'Later', 'blocked' => true, 'blocked_reason' => 'Pending']);
    $task->forceFill(['maybe_on' => Task::today()])->save();
    $board->complete($board->rows($list)->sole());
    expect((new TaskBoard($user))->undo())->toBeNull()
        ->and($board->undo()->blocked_reason)->toBe('Pending')
        ->and($board->rows($list)->sole()->maybe_on)->toBe(Task::today())
        ->and($board->undo())->toBeNull();
});

test('terminal undo refuses changed tasks and foreign dismissals', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $board->add($user->inbox(), 'Original');
    $task = $board->rows($user->inbox())->sole();
    $other = new TaskBoard(User::factory()->create());
    expect(fn () => $other->dismiss($task))->toThrow(TaskUnavailableException::class);
    $board->complete($task);
    $task->fresh()->update(['title' => 'Changed']);
    expect(fn () => $board->undo())->toThrow(TaskChangedException::class);
    expect($task->refresh()->isComplete())->toBeTrue();
});

test('linking and unlinking keep the plan and project of each subtask in sync', function (PlanningDestination $destination) {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $project = $user->todoLists()->create(['name' => 'Essays']);
    $list = $board->planning($destination);
    $board->add($list, 'Draft');
    $task = $board->rows($list)->sole();
    if ($destination === PlanningDestination::Maybe) {
        $board->move($task, $destination);
    }
    $child = $list->tasks()->create(['title' => 'Outline', 'parent_id' => $task->id]);
    $board->link($board->rows($list)->sole(), $project->id);
    $linked = $board->rows($project)->sole();
    expect($linked->todo_list_id)->toBe($list->isInbox() ? $project->id : $list->id)
        ->and($linked->maybe_on)->toBe($destination === PlanningDestination::Maybe ? Task::today() : null)
        ->and($child->refresh()->project_id)->toBe($project->id)
        ->and($child->todo_list_id)->toBe($linked->todo_list_id);
    $board->link($linked, null);
    expect($board->rows($list)->sole()->project_id)->toBeNull()
        ->and($child->refresh()->todo_list_id)->toBe($list->id)
        ->and($child->project_id)->toBeNull()
        ->and($child->parent_id)->toBe($task->id);
})->with(PlanningDestination::cases());

test('terminal project linking rechecks ownership, project availability and stale tasks', function () {
    $user = User::factory()->create();
    $board = new TaskBoard($user);
    $other = User::factory()->create();
    $foreign = $other->todoLists()->create(['name' => 'Foreign']);
    $project = $user->todoLists()->create(['name' => 'Essays']);
    $list = $user->inbox();
    $board->add($list, 'Pitch');
    $shown = $board->rows($list)->sole();
    expect($board->projects()->sole()->id)->toBe($project->id);
    $project->update(['finished_at' => now()]);
    foreach ([$foreign, $project, $list] as $invalid) {
        expect(fn () => $board->link($shown, $invalid->id))->toThrow(InvalidTaskMoveException::class);
    }
    expect(fn () => (new TaskBoard($other))->link($shown, $foreign->id))->toThrow(TaskUnavailableException::class);
    $shown->fresh()->update(['title' => 'Changed']);
    expect(fn () => $board->link($shown, null))->toThrow(TaskChangedException::class);
    expect($shown->refresh()->project_id)->toBeNull();
});
