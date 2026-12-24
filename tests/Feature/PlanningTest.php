<?php

use App\Models\Task;
use App\Models\User;

test('today is private, supports rapid capture and keeps unfinished tasks across midnight', function () {
    $user = User::factory()->create();
    $existing = $user->todoLists()->create(['name' => 'Today']);
    $this->get('/today')->assertRedirect(route('login'));
    $this->actingAs($user)->get('/today')->assertOk()->assertSee('What do you need to do today?');
    $today = $user->planningList('today');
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
    $today = $user->planningList('today');
    $project = $today->tasks()->create(['title' => 'Launch now', 'notes' => 'Preserved']);
    $project->forceFill(['is_project' => true])->save();
    $child = $today->tasks()->create(['title' => 'Child', 'parent_id' => $project->id]);
    $target = $user->planningList($destination);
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
    $list = $user->planningList('today');
    $task = $list->tasks()->create(['title' => 'Group']);
    $child = $list->tasks()->create(['title' => 'Nested', 'parent_id' => $task->id]);
    $this->actingAs($user)->patchJson(route('tasks.plan', $task), ['destination' => 'other'])->assertUnprocessable();
    $this->patchJson(route('tasks.plan', $child), ['destination' => 'inbox'])->assertStatus(409);
    expect($list->tasks()->count())->toBe(2);
});

test('only unfinished Maybe tasks and their children return to Inbox at Amsterdam midnight', function () {
    $this->travelTo(now('Europe/Amsterdam')->setTime(23, 59));
    $user = User::factory()->create();
    $today = $user->planningList('today');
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
    $this->get('/today')->assertSeeInOrder(['>For sure</h2>', 'Committed', '>Maybe</h2>', 'Optional'], false);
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
    $today = $user->planningList('today');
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
    $this->get('/today')->assertSeeInOrder(['>Maybe</h2>', 'value="First"', 'value="Middle"', 'value="Last"'], false);
    $this->patchJson(route('tasks.order', $today), ['moved_id' => $middle->id, 'ids' => [$middle->id]])->assertNoContent();
    expect($middle->fresh()->maybe_on)->toBeNull();
});

test('a stale or foreign drop cannot change Today membership', function () {
    $user = User::factory()->create();
    $today = $user->planningList('today');
    $task = $today->tasks()->create(['title' => 'Keep here']);
    $other = User::factory()->create()->planningList('today')->tasks()->create(['title' => 'Private']);
    $url = route('tasks.order', [$today, 'maybe' => 1]);
    $this->actingAs($user)->patchJson($url, ['moved_id' => $task->id, 'ids' => [$other->id]])->assertConflict();
    $this->patchJson($url, ['moved_id' => $other->id, 'ids' => [$other->id]])->assertConflict();
    expect($task->fresh()->maybe_on)->toBeNull()->and($other->fresh()->maybe_on)->toBeNull();
});
