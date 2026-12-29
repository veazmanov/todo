<?php

use App\Enums\PlanningDestination;
use App\Models\User;

test('ordinary tasks support nested subtasks, progress, ordering and planning moves', function () {
    $user = User::factory()->create();
    $list = $user->planningList(PlanningDestination::Today);
    $this->actingAs($user)->postJson(route('tasks.store', $list), [
        'title' => 'Trip', 'new_subtasks' => ['Pack', 'Check in'],
    ])->assertCreated();
    $parent = $list->openTasks()->sole();
    expect($parent->is_project)->toBeFalse();
    [$pack, $check] = $parent->subtasks;
    $this->get($parent->taskUrl())->assertOk()->assertSee('Pack')->assertDontSee('Finish project');
    $this->patchJson(route('projects.order', [$list, $parent]), ['ids' => [$check->id, $pack->id]])->assertNoContent();
    expect($parent->subtasks()->pluck('title')->all())->toBe(['Check in', 'Pack']);
    $this->post(route('projects.store', [$list, $pack]), ['title' => 'Passport'])->assertRedirect($pack->taskUrl());
    $this->patchJson(route('tasks.update', $pack), ['title' => 'Pack', 'new_subtasks' => ['Shoes']])->assertOk();
    expect($pack->subtasks()->count())->toBe(2)->and($pack->fresh()->is_project)->toBeFalse();
    $this->patch(route('tasks.toggle', $check))->assertRedirect($parent->taskUrl());
    $this->get('/today')->assertSee('1/2 done')->assertDontSee('Passport');
    $this->patch(route('tasks.toggle', $parent))->assertRedirect('/today');
    expect($pack->fresh()->isComplete())->toBeFalse();
    $this->patch(route('tasks.toggle', $parent));
    $this->patch(route('tasks.plan', $parent), ['destination' => 'this-week'])->assertRedirect('/today');
    expect($list->tasks()->count())->toBe(0)->and($user->planningList(PlanningDestination::ThisWeek)->tasks()->count())->toBe(5);
    $this->deleteJson(route('tasks.destroy', $parent))->assertUnprocessable();
    $this->delete(route('tasks.destroy', $parent), ['confirm_project' => 1])->assertRedirect('/this-week');
    expect($user->planningList(PlanningDestination::ThisWeek)->tasks()->count())->toBe(0);
});

test('subtask creation validates all titles before saving and respects ownership', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $task = $list->tasks()->create(['title' => 'Private']);
    $this->actingAs($user)->patchJson(route('tasks.update', $task), [
        'title' => 'Edited', 'new_subtasks' => ['Valid', ' '],
    ])->assertUnprocessable();
    expect($task->fresh()->title)->toBe('Private')->and($task->subtasks()->count())->toBe(0);
    $other = User::factory()->create();
    $this->actingAs($other)->get($task->taskUrl())->assertNotFound();
    $this->post(route('projects.store', [$other->inbox(), $task]), ['title' => 'Wrong'])->assertNotFound();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Private', 'new_subtasks' => ['Wrong']])->assertNotFound();
});
