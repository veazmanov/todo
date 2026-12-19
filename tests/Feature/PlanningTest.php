<?php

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
