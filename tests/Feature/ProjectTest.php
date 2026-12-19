<?php

use App\Models\User;

test('conversion retains the task and shows a searchable editable goal separately from notes', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $task = $list->tasks()->create(['title' => 'Launch', 'notes' => 'Checklist', 'tags' => ['work'], 'completed_at' => now()]);
    $this->actingAs($user)->patchJson(route('tasks.update', $task), [
        'title' => 'Launch', 'convert' => true, 'goal' => 'Ship by Friday',
    ])->assertOk()->assertJson(['redirect' => route('projects.show', $task)]);
    expect($task->refresh()->is_project)->toBeTrue()->and($task->completed_at)->toBeNull()->and($task->tags)->toBe(['work']);
    $this->get($task->taskUrl())->assertOk()->assertSeeInOrder(['Ship by Friday', 'Checklist']);
    $this->get('/search?q=Friday')->assertSee('Launch');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Launch', 'goal' => 'Deliver'])->assertOk();
    expect($task->fresh()->goal)->toBe('Deliver');
});

test('nested projects keep subtasks scoped through reordering, completion, moves and deletion', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $root = $list->tasks()->create(['title' => 'Root']);
    $this->actingAs($user)->patchJson(route('tasks.update', $root), ['title' => 'Root', 'convert' => true])->assertOk();
    $root->refresh();
    foreach (['Child', 'Sibling'] as $title) {
        $this->post(route('projects.store', [$list, $root]), compact('title'))->assertRedirect($root->taskUrl());
    }
    [$child, $sibling] = $root->subtasks;
    $this->patchJson(route('projects.order', [$list, $root]), ['ids' => [$sibling->id, $child->id]])->assertNoContent();
    $this->get($root->taskUrl())->assertSeeInOrder(['Sibling', 'Child']);
    $this->patchJson(route('tasks.update', $child), ['title' => 'Child', 'convert' => true])->assertOk();
    $child->refresh();
    $this->post(route('projects.store', [$list, $child]), ['title' => 'Leaf'])->assertRedirect($child->taskUrl());
    $leaf = $child->subtasks()->sole();
    $this->patch(route('tasks.toggle', $leaf))->assertRedirect($child->taskUrl());
    $this->get($root->taskUrl())->assertSee('1/1 done')->assertDontSee('Leaf');
    $this->get(route('lists.show', $list))->assertSee('0/2 done')->assertDontSee('Sibling');
    $other = $user->todoLists()->create(['name' => 'Next']);
    $this->patchJson(route('tasks.update', $root), ['title' => 'Root', 'todo_list_id' => $other->id])->assertOk();
    expect($other->tasks()->count())->toBe(4)->and($other->openTasks()->count())->toBe(1);
    $this->deleteJson(route('tasks.destroy', $root))->assertUnprocessable();
    $this->delete(route('tasks.destroy', $root), ['confirm_project' => 1])->assertRedirect();
    expect($other->tasks()->count())->toBe(0);
});

test('projects reject cross-list and unauthorised access', function () {
    $user = User::factory()->create();
    $task = $user->inbox()->tasks()->create(['title' => 'Secret']);
    $this->actingAs($user)->get(route('projects.show', $task))->assertNotFound();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Secret', 'convert' => true])->assertOk();
    $other = User::factory()->create();
    $this->actingAs($other)->get(route('projects.show', $task))->assertNotFound();
    $this->post(route('projects.store', [$other->inbox(), $task]), ['title' => 'Wrong'])->assertNotFound();
    $this->patchJson(route('projects.order', [$other->inbox(), $task]), ['ids' => [1]])->assertNotFound();
});
