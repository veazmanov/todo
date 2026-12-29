<?php

use App\Enums\PlanningDestination;
use App\Models\User;

test('the sidebar provisions a single protected Inbox without changing similarly named lists', function () {
    $user = User::factory()->create();
    $existing = $user->todoLists()->create(['name' => 'Inbox']);

    $this->actingAs($user)->get(route('lists.overview'))->assertOk()->assertSee('Quick capture');
    $inbox = $user->todoLists()->where('system_key', 'inbox')->sole();
    $this->get(route('lists.show', $inbox))->assertOk()->assertDontSee('Delete list');
    $this->patch(route('lists.update', $inbox), ['name' => 'Other'])->assertForbidden();
    $this->delete(route('lists.destroy', $inbox))->assertForbidden();

    expect($user->todoLists()->where('name', 'Inbox')->count())->toBe(2)
        ->and($existing->fresh()->isInbox())->toBeFalse();
});

test('quick capture saves notes and details can be edited or cleared after completion', function () {
    $user = User::factory()->create();
    $inbox = $user->inbox();
    $this->actingAs($user)->postJson(route('tasks.store', $inbox), [
        'title' => 'Read', 'notes' => "One\nTwo",
    ])->assertCreated()->assertJson(['saved' => true]);

    $task = $inbox->tasks()->sole();
    expect($task->notes)->toBe("One\nTwo");
    $this->patch(route('tasks.update', $task), ['title' => 'Read later'])->assertRedirect();
    expect($task->fresh()->notes)->toBe("One\nTwo");
    $this->patch(route('tasks.toggle', $task));
    $this->get(route('lists.show', $inbox))->assertSee('Details for Read later');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Read later', 'notes' => 'Updated'])->assertOk();
    expect($task->fresh()->notes)->toBe('Updated');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Read later', 'notes' => ''])->assertOk();
    expect($task->fresh()->notes)->toBeNull()->and($task->fresh()->isComplete())->toBeTrue();
});

test('capture validates notes and respects list ownership', function () {
    $user = User::factory()->create();
    $list = $user->todoLists()->create(['name' => 'Personal']);
    $this->actingAs($user)->postJson(route('tasks.store', $list), [
        'title' => 'Test', 'notes' => str_repeat('a', 2001),
    ])->assertJsonValidationErrors('notes');
    expect($list->tasks()->count())->toBe(0);
    $this->postJson(route('tasks.store', $list), ['title' => 'Test'])->assertCreated();
    $other = User::factory()->create();
    $this->actingAs($other)->postJson(route('tasks.store', $user->inbox()), ['title' => 'Test'])->assertNotFound();
    $this->patchJson(route('tasks.update', $list->tasks()->sole()), ['title' => 'Test', 'notes' => 'Private'])->assertNotFound();
});

test('typing a title surfaces similar open tasks from any project', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $user->planningList(PlanningDestination::ThisWeek)->tasks()->create(['title' => 'Call the plant nursery', 'project_id' => $project->id]);
    $user->inbox()->tasks()->create(['title' => 'Call mum about the summer']);
    $user->inbox()->tasks()->create(['title' => 'Phone nursery', 'completed_at' => now()]);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Nursery secret']);
    $this->actingAs($user)->getJson(route('tasks.similar', ['title' => 'Ring NURSERY']))->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.title', 'Call the plant nursery')->assertJsonPath('0.place', 'Garden · This Week');
    $this->getJson(route('tasks.similar', ['title' => 'call plant nursery']))->assertJsonCount(1);
    $this->getJson(route('tasks.similar', ['title' => 'to %']))->assertExactJson([]);
});

test('quick add keeps the chosen project selected for the next task', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $this->actingAs($user)->post(route('tasks.store', $user->planningList(PlanningDestination::ThisWeek)), ['title' => 'Prune', 'project_id' => $project->id])
        ->assertRedirect('/this-week');
    $response = $this->get('/this-week')->assertOk();
    expect(str($response->getContent())->before('data-order="'.route('tasks.order', $user->planningList(PlanningDestination::ThisWeek)))->toString())
        ->toMatch('/value="'.$project->id.'"\s+selected/');
});
