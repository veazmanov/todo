<?php

use App\Enums\PlanningDestination;
use App\Models\Task;
use App\Models\User;

test('today is private, supports rapid capture and keeps unfinished tasks across midnight', function () {
    $user = User::factory()->create();
    $existing = $user->todoLists()->create(['name' => 'Today']);
    $this->get('/today')->assertRedirect(route('login'));
    $this->actingAs($user)->get('/today')->assertOk()->assertSee('What do you need to do today?');
    $today = $user->planningList(PlanningDestination::Today);
    expect($today->id)->not->toBe($existing->id);
    $this->post(route('tasks.store', $today), ['title' => 'Buy pencils'])->assertRedirect('/today');
    $task = $today->tasks()->sole();
    $this->travel(1)->day();
    $this->get('/today')->assertSee('Buy pencils')->assertSee('Actions for Buy pencils')->assertSee('Move to')->assertDontSee('Delete list');
    $this->patch(route('tasks.toggle', $task))->assertRedirect('/today');
    expect($today->openTasks()->count())->toBe(0);
    $this->delete(route('lists.destroy', $today))->assertForbidden();
    $this->patch(route('lists.update', $today), ['name' => 'Other'])->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/today')->assertDontSee('Buy pencils');
    $this->patch(route('tasks.plan', $task), ['destination' => 'inbox'])->assertNotFound();
});

test('one click moves a project without duplicating it or dropping its children', function (string $destination) {
    $user = User::factory()->create();
    $today = $user->planningList(PlanningDestination::Today);
    $project = $today->tasks()->create(['title' => 'Launch now', 'notes' => 'Preserved']);
    $project->forceFill(['is_project' => true])->save();
    $child = $today->tasks()->create(['title' => 'Child', 'parent_id' => $project->id]);
    $target = $user->planningList(PlanningDestination::from($destination));
    $this->actingAs($user)->patch(route('tasks.plan', $project), ['destination' => $destination])
        ->assertRedirect('/today')->assertSessionHas('moved_to', $target->name);
    $this->get('/today')->assertDontSee('Launch now');
    $this->get($target->pageUrl())->assertOk()->assertSee('Launch now');
    expect($project->refresh()->notes)->toBe('Preserved')
        ->and($target->openTasks()->sole()->id)->toBe($project->id)
        ->and($child->fresh()->todo_list_id)->toBe($target->id)
        ->and($today->tasks()->count())->toBe(0);
    $this->patch(route('tasks.plan', $project), ['destination' => 'today'])->assertRedirect($target->pageUrl());
    expect($today->tasks()->count())->toBe(2);
})->with(['this-week', 'inbox', 'someday']);

test('invalid destinations and individual nested moves are rejected', function () {
    $user = User::factory()->create();
    $list = $user->planningList(PlanningDestination::Today);
    $task = $list->tasks()->create(['title' => 'Group']);
    $child = $list->tasks()->create(['title' => 'Nested', 'parent_id' => $task->id]);
    $this->actingAs($user)->patchJson(route('tasks.plan', $task), ['destination' => 'other'])->assertUnprocessable();
    $this->patchJson(route('tasks.plan', $child), ['destination' => 'inbox'])->assertStatus(409);
    expect($list->tasks()->count())->toBe(2);
});

test('only unfinished Maybe tasks and their children return to Inbox at Amsterdam midnight', function () {
    $this->travelTo(now('Europe/Amsterdam')->setTime(23, 59));
    $user = User::factory()->create();
    $today = $user->planningList(PlanningDestination::Today);
    $sure = $today->tasks()->create(['title' => 'Committed']);
    $this->actingAs($user)->post(route('tasks.store', $today), ['title' => 'Optional', 'maybe' => 1])->assertRedirect('/today');
    $maybe = $today->tasks()->whereTitle('Optional')->firstOrFail();
    $child = $today->tasks()->create(['title' => 'Nested', 'parent_id' => $maybe->id]);
    $done = $today->tasks()->create(['title' => 'Finished']);
    $this->patch(route('tasks.plan', $sure), ['destination' => 'maybe'])->assertRedirect();
    expect($sure->fresh()->maybe_on)->not->toBeNull();
    $this->patch(route('tasks.plan', $sure), ['destination' => 'today'])->assertRedirect();
    $this->patch(route('tasks.plan', $done), ['destination' => 'maybe'])->assertRedirect();
    $this->patch(route('tasks.toggle', $done))->assertRedirect();
    $this->get('/today')->assertSeeInOrder(['>For sure</h2>', 'Committed', '>If time permits</h2>', 'Optional'], false);
    $this->patchJson(route('tasks.order', [$today, 'maybe' => 1]), ['ids' => [$maybe->id]])->assertNoContent();
    $this->artisan('tasks:return-maybes')->assertSuccessful();
    expect($maybe->fresh()->todo_list_id)->toBe($today->id);
    $this->travel(1)->minute();
    $this->artisan('tasks:return-maybes')->assertSuccessful();
    $inbox = $user->inbox();
    expect($inbox->openTasks()->sole()->id)->toBe($maybe->id)
        ->and($maybe->fresh()->maybe_on)->toBeNull()
        ->and($child->fresh()->todo_list_id)->toBe($inbox->id)
        ->and($today->openTasks()->sole()->id)->toBe($sure->id)
        ->and($today->completedTasks()->sole()->id)->toBe($done->id);
});

test('dragging between Today sections saves the drop position and works with an empty destination', function () {
    $user = User::factory()->create();
    $today = $user->planningList(PlanningDestination::Today);
    $this->actingAs($user)->get('/today')->assertSee('data-today-section="maybe"', false);
    foreach (['First', 'Last', 'Middle'] as $position => $title) {
        $tasks[] = $today->tasks()->create(compact('title', 'position'));
    }
    [$first, $last, $middle] = $tasks;
    $maybe = route('tasks.order', [$today, 'maybe' => 1]);
    foreach ([$first, $last] as $task) {
        $ids[] = $task->id;
        $this->patchJson($maybe, ['moved_id' => $task->id, 'ids' => $ids])->assertNoContent();
    }
    $this->patchJson($maybe, ['moved_id' => $middle->id, 'ids' => [$first->id, $middle->id, $last->id]])->assertNoContent();
    expect($middle->fresh()->maybe_on)->toBe(Task::today());
    $this->get('/today')->assertSeeInOrder(['>If time permits</h2>', 'value="First"', 'value="Middle"', 'value="Last"'], false);
    $this->patchJson(route('tasks.order', $today), ['moved_id' => $middle->id, 'ids' => [$middle->id]])->assertNoContent();
    expect($middle->fresh()->maybe_on)->toBeNull();
});

test('a stale or foreign drop cannot change Today membership', function () {
    $user = User::factory()->create();
    $today = $user->planningList(PlanningDestination::Today);
    $task = $today->tasks()->create(['title' => 'Keep here']);
    $other = User::factory()->create()->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Private']);
    $url = route('tasks.order', [$today, 'maybe' => 1]);
    $this->actingAs($user)->patchJson($url, ['moved_id' => $task->id, 'ids' => [$other->id]])->assertConflict();
    $this->patchJson($url, ['moved_id' => $other->id, 'ids' => [$other->id]])->assertConflict();
    expect($task->fresh()->maybe_on)->toBeNull()->and($other->fresh()->maybe_on)->toBeNull();
});

test('deferring a task keeps it in Scheduled for two Amsterdam calendar weeks', function () {
    $this->travelTo(now(Task::TIMEZONE)->setDate(2026, 3, 20)->setTime(0, 15));
    $user = User::factory()->create();
    $task = $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Check seedlings']);
    $task->forceFill(['maybe_on' => Task::today(), 'reminder_sent_at' => now(), 'email_reminder' => true])->save();

    $this->actingAs($user)->get('/today')->assertSeeInOrder(['Defer', route('tasks.defer', $task), '2 weeks']);
    $this->patch(route('tasks.defer', $task))->assertRedirect('/today');
    expect($task->refresh()->remind_on)->toBe('2026-04-03')
        ->and($task->maybe_on)->toBeNull()
        ->and($task->reminder_sent_at)->toBeNull()
        ->and($task->email_reminder)->toBeTrue();

    $this->travelTo(now(Task::TIMEZONE)->setDate(2026, 4, 2)->setTime(23, 59));
    $this->get('/today')->assertDontSee('Check seedlings');
    $this->get('/scheduled')->assertSee('Check seedlings');
    $this->travel(1)->minute();
    $this->get('/today')->assertSee('Actions for Check seedlings');
    $this->get('/scheduled')->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty());
});

test('another user cannot defer a task', function () {
    $task = User::factory()->create()->inbox()->tasks()->create(['title' => 'Renew pass']);
    $this->actingAs(User::factory()->create())->patch(route('tasks.defer', $task))->assertNotFound();
    expect($task->fresh()->remind_on)->toBeNull();
});

test('tasks added or moved to This Week go to the top while other lists append', function () {
    $user = User::factory()->create();
    $week = $user->planningList(PlanningDestination::ThisWeek);
    $this->actingAs($user);
    foreach (['First', 'Second'] as $title) {
        $this->post(route('tasks.store', $week), compact('title'))->assertRedirect('/this-week');
        $this->post(route('tasks.store', $user->inbox()), compact('title'));
    }
    $untouched = $week->tasks()->whereTitle('First')->sole();
    $this->travel(1)->day();
    $moved = $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Moved']);
    $this->patch(route('tasks.plan', $moved), ['destination' => 'this-week'])->assertRedirect('/today');

    expect($week->openTasks()->pluck('title')->all())->toBe(['Moved', 'Second', 'First'])
        ->and($user->inbox()->openTasks()->pluck('title')->all())->toBe(['First', 'Second'])
        ->and($untouched->fresh()->updated_at->equalTo($untouched->updated_at))->toBeTrue();
});

test('Someday merges into each owner’s inbox without losing history or changing subtask order', function () {
    $user = User::factory()->create();
    $inbox = $user->inbox();
    $first = $inbox->tasks()->create(['title' => 'Existing', 'position' => 7]);
    $old = $user->todoLists()->create(['system_key' => 'someday', 'name' => 'Someday']);
    $parent = $old->tasks()->create(['title' => 'Later', 'notes' => 'Keep']);
    $child = $old->tasks()->create(['title' => 'Step', 'parent_id' => $parent->id, 'position' => 2, 'completed_at' => now()]);
    $deleted = $old->tasks()->create(['title' => 'Dismissed']);
    $deleted->delete();
    $other = User::factory()->create();
    $only = $other->todoLists()->create(['system_key' => 'someday', 'name' => 'Someday']);
    $migration = require database_path('migrations/2026_12_29_145142_merge_someday_into_inbox.php');
    $migration->up();

    expect($inbox->openTasks()->pluck('id')->all())->toBe([$first->id, $parent->id])
        ->and($parent->refresh()->notes)->toBe('Keep')
        ->and($child->refresh()->todo_list_id)->toBe($inbox->id)
        ->and($child->position)->toBe(2)
        ->and($child->isComplete())->toBeTrue()
        ->and($deleted->refresh()->todo_list_id)->toBe($inbox->id)
        ->and($deleted->trashed())->toBeTrue()
        ->and($other->inbox()->id)->toBe($only->id);
    expect($user->todoLists()->where('system_key', 'someday')->exists())->toBeFalse();
});

test('a completed task cannot be moved and the browser explains why', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $task = $list->tasks()->create(['title' => 'Done', 'completed_at' => now()]);
    $url = route('tasks.plan', $task);
    $this->actingAs($user)->patchJson($url, ['destination' => 'today'])
        ->assertConflict()->assertJsonPath('message', 'Task already completed. Reopen it before making changes.');
    $this->patch($url, ['destination' => 'today'])->assertRedirect($list->pageUrl());
    $this->get($list->pageUrl())->assertSee('Task already completed. Reopen it before making changes.');
    expect($task->refresh()->todo_list_id)->toBe($list->id);
    $this->actingAs(User::factory()->create())->patchJson($url, ['destination' => 'today'])->assertNotFound();
});

test('Someday/Maybe is separate from Inbox and survives the overnight rollover', function () {
    $user = User::factory()->create();
    $inbox = $user->inbox();
    $task = $inbox->tasks()->create(['title' => 'Park this']);
    $inbox->tasks()->create(['title' => 'Still unprocessed']);
    $this->actingAs($user)->get('/someday')->assertOk()->assertSee('Someday/Maybe')->assertDontSee('Park this');
    $this->patch(route('tasks.plan', $task), ['destination' => 'someday'])->assertSessionHas('moved_to', 'Someday/Maybe');
    $this->travel(2)->days();
    $this->artisan('tasks:return-maybes')->assertSuccessful();
    $this->get('/someday')->assertSee('Park this')->assertDontSee('Still unprocessed');
    $this->get($inbox->pageUrl())->assertSee('Still unprocessed')->assertDontSee('Park this');
    $this->get('/today')->assertSee('If time permits')->assertDontSee('Park this');
    $this->patch(route('tasks.plan', $task), ['destination' => 'inbox'])->assertRedirect('/someday');
    expect($task->refresh()->todo_list_id)->toBe($inbox->id);
});

test('Someday project tasks remain visible without becoming automatic next steps', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $task = $project->tasks()->create(['title' => 'Build a greenhouse']);
    $this->actingAs($user)->patch(route('tasks.plan', $task), ['destination' => 'someday'])->assertRedirect();
    expect($project->nextStep())->toBeNull()
        ->and($project->urgency($task->refresh()))->toBe('Someday/Maybe');
    $this->get($project->pageUrl())->assertSee('Build a greenhouse');
});
