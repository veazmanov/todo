<?php

use App\Enums\PlanningDestination;
use App\Models\Task;
use App\Models\User;

test('undoing a dismissal restores the task with only the subtasks dismissed with it', function () {
    $user = User::factory()->create();
    $list = $user->planningList(PlanningDestination::Today);
    $task = $list->tasks()->create(['title' => 'Pack']);
    $child = $list->tasks()->create(['title' => 'Clothes', 'parent_id' => $task->id]);
    $leaf = $list->tasks()->create(['title' => 'Socks', 'parent_id' => $child->id]);
    $earlier = $list->tasks()->create(['title' => 'Skis', 'parent_id' => $task->id]);
    $this->actingAs($user)->delete(route('tasks.destroy', $earlier));
    $this->travel(1)->minute();

    $this->delete(route('tasks.destroy', $task), ['confirm_project' => 1])->assertRedirect('/today');
    expect(Task::count())->toBe(0);
    $this->get('/today')->assertSee('Dismissed “Pack”')->assertDontSee('Actions for Pack');
    $this->post(route('undo'), ['undo' => session('undo.id')])->assertRedirect('/today');
    expect(Task::pluck('id')->sort()->values()->all())->toBe([$task->id, $child->id, $leaf->id]);
});

test('undoing a completion restores the pin and blocked details', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $task = $project->tasks()->create(['title' => 'Fence', 'blocked' => true, 'blocked_reason' => 'Neighbour', 'follow_up_on' => '2027-01-05']);
    $task->forceFill(['is_next_step' => true])->save();
    $this->actingAs($user)->patch(route('tasks.toggle', $task), ['return_to' => 'today'])->assertRedirect('/today');
    expect($task->fresh()->isComplete())->toBeTrue();
    $this->post(route('undo'), ['undo' => session('undo.id')])->assertRedirect('/today');
    $task->refresh();
    expect($task->only('blocked', 'blocked_reason', 'is_next_step', 'follow_up_on', 'completed_at'))->toBe([
        'blocked' => true, 'blocked_reason' => 'Neighbour', 'is_next_step' => true, 'follow_up_on' => '2027-01-05', 'completed_at' => null,
    ]);
});

test('only the latest action can be undone, once', function () {
    $user = User::factory()->create();
    [$first, $second] = collect(['First', 'Second'])->map(fn ($title) => $user->inbox()->tasks()->create(compact('title')))->all();
    $this->actingAs($user)->delete(route('tasks.destroy', $first));
    $stale = session('undo.id');
    $this->delete(route('tasks.destroy', $second));
    $latest = session('undo.id');
    $this->post(route('undo'), ['undo' => $stale])->assertConflict();
    $this->post(route('undo'), ['undo' => $latest])->assertRedirect();
    $this->post(route('undo'), ['undo' => $latest])->assertConflict();
    expect(Task::pluck('title')->all())->toBe(['Second']);
});

test('dismissed tasks are purged after thirty days', function () {
    $list = User::factory()->create()->inbox();
    $old = $list->tasks()->create(['title' => 'Old']);
    $recent = $list->tasks()->create(['title' => 'Recent']);
    $open = $list->tasks()->create(['title' => 'Open']);
    $old->dismiss();
    $this->travel(20)->days();
    $recent->dismiss();
    $this->travel(11)->days();
    $this->artisan('tasks:purge-dismissed')->assertSuccessful();
    expect(Task::withTrashed()->pluck('id')->all())->toBe([$recent->id, $open->id]);
});
