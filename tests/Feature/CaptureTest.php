<?php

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
