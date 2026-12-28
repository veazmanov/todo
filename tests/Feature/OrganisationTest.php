<?php

use App\Models\User;
use App\Notifications\TaskReminder;
use Illuminate\Support\Facades\Notification;

test('a scheduled task disappears until Amsterdam midnight and stays due until completion', function () {
    $this->travelTo(now()->parse('2026-12-20 22:59:00 UTC'));
    $user = User::factory()->create();
    $list = $user->todoLists()->create(['name' => 'Work']);
    $this->actingAs($user)->postJson(route('tasks.store', $list), [
        'title' => 'Send tutorial times', 'remind_on' => '2026-12-21',
    ])->assertCreated();
    $task = $list->tasks()->sole();
    expect($list->openTasks()->count())->toBe(0);
    foreach (['/overview', '/search?q=tutorial', '/lists/'.$list->id] as $path) {
        $this->get($path)->assertOk()->assertDontSee('Send tutorial times');
    }
    $this->get('/scheduled')->assertOk()->assertSee('Send tutorial times');
    $this->travel(1)->minute();
    $this->get('/scheduled')->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty());
    $this->get('/overview')->assertSee('Send tutorial times');
    $this->get('/search?q=tutorial')->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1);
    $this->travel(2)->days();
    $this->get('/lists/'.$user->inbox()->id)->assertSee('Send tutorial times');
    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    $this->get('/lists/'.$user->inbox()->id)->assertSee('Completed “Send tutorial times”');
    $this->get('/lists/'.$user->inbox()->id)->assertDontSee('Send tutorial times');
});

test('email is opt in, once per date, and skips completed tasks', function () {
    Notification::fake();
    $this->travelTo(now()->parse('2026-12-21 07:59:00 UTC'));
    $user = User::factory()->create();
    $list = $user->inbox();
    $fields = ['title' => 'Tutorial', 'remind_on' => '2026-12-21', 'email_reminder' => true];
    $task = $list->tasks()->create($fields);
    $list->tasks()->create(['completed_at' => now()] + $fields);
    $list->tasks()->create(['email_reminder' => false] + $fields);
    $this->artisan('tasks:remind')->assertSuccessful();
    Notification::assertNothingSent();
    $this->travel(1)->minute();
    $this->artisan('tasks:remind')->assertSuccessful();
    $this->artisan('tasks:remind')->assertSuccessful();
    Notification::assertSentToTimes($user, TaskReminder::class, 1);
    $this->actingAs($user)->patchJson(route('tasks.update', $task), ['remind_on' => '2026-12-22'] + $fields)->assertOk();
    $this->travel(1)->day();
    $this->artisan('tasks:remind')->assertSuccessful();
    Notification::assertSentToTimes($user, TaskReminder::class, 2);
    $this->patchJson(route('tasks.update', $task), ['title' => 'Tutorial', 'remind_on' => null])->assertOk();
    expect($task->fresh()->email_reminder)->toBeFalse();
});

test('moving tasks preserves notes and search is private', function () {
    $user = User::factory()->create();
    $other = User::factory()->create()->inbox();
    $other->tasks()->create(['title' => 'Private needle']);
    $list = $user->todoLists()->create(['name' => 'Work']);
    $task = $user->inbox()->tasks()->create(['title' => 'Mine', 'notes' => 'needle']);
    $this->actingAs($user)->patchJson(route('tasks.update', $task), ['title' => 'Mine', 'todo_list_id' => $other->id])->assertNotFound();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Mine', 'todo_list_id' => $list->id])->assertOk();
    expect($task->fresh()->todo_list_id)->toBe($list->id);
    $this->get('/search?q=needle')->assertOk()->assertSee('Mine')->assertDontSee('Private needle');
    $this->get('/search?q=missing')->assertDontSee('Mine');
});

test('list and task orders are scoped, complete and persistent', function () {
    $user = User::factory()->create();
    $a = $user->todoLists()->create(['name' => 'A', 'position' => 0]);
    $b = $user->todoLists()->create(['name' => 'B', 'position' => 1]);
    $this->actingAs($user)->patchJson('/order/lists', ['ids' => [$b->id, $a->id]])->assertNoContent();
    expect($a->fresh()->position)->toBe(1);
    $this->patchJson('/order/lists', ['ids' => [$user->inbox()->id, $a->id]])->assertStatus(409);
    $first = $a->tasks()->create(['title' => 'First', 'position' => 0]);
    $last = $a->tasks()->create(['title' => 'Last', 'position' => 1]);
    $route = route('tasks.order', $a);
    $this->patchJson($route, ['ids' => [$last->id]])->assertStatus(409);
    $this->patchJson($route, ['ids' => [$last->id, $first->id]])->assertNoContent();
    expect($a->tasks()->pluck('title')->all())->toBe(['Last', 'First']);
    $this->actingAs(User::factory()->create())->patchJson($route, ['ids' => [$first->id, $last->id]])->assertNotFound();
});
