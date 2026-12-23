<?php

use App\Models\Task;
use App\Models\User;

test('legacy notes can be expanded into searchable titled notes and a URL', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $task = $list->tasks()->create(['title' => 'Draft', 'notes' => 'Old text', 'tags' => ['retired']]);
    expect($task->noteEntries())->toBe([['title' => 'Notes', 'body' => 'Old text']]);
    $entries = [...$task->noteEntries(), ['title' => 'Decisions', 'body' => 'Use café tables']];
    $this->actingAs($user)->patchJson(route('tasks.update', $task), [
        'title' => 'Draft', 'url' => 'https://example.org/brief', 'note_entries' => $entries,
    ])->assertOk();
    $this->patch(route('tasks.update', $task), ['title' => 'Meeting']);
    expect($task->refresh()->noteEntries())->toBe($entries)->and($task->notes)->toBeNull();
    $this->get(route('lists.show', $list))->assertSee('https://example.org/brief')->assertDontSee('retired');
    foreach (['brief', 'Decisions', 'café', 'Old text'] as $term) {
        $this->get(route('search', ['q' => $term]))->assertOk()->assertSee('Meeting');
    }
    $this->get(route('search', ['q' => 'retired']))->assertDontSee('Meeting');
    $this->patchJson(route('tasks.update', $task), ['title' => 'Meeting', 'url' => null, 'note_entries' => []])->assertOk();
    expect($task->refresh()->noteEntries())->toBe([])->and($task->url)->toBeNull();
});

test('notes need a title and links must be http or https', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('tasks.store', $user->inbox()), [
        'title' => 'Test', 'url' => 'javascript:alert(1)', 'note_entries' => [['body' => 'Test']],
    ])->assertJsonValidationErrors(['url', 'note_entries.0.title']);
});

test('blocked view orders open tasks across owned lists and highlights follow ups', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $other = $user->todoLists()->create(['name' => 'Office', 'position' => 1]);
    $today = now(Task::TIMEZONE);
    $list->tasks()->create(['title' => 'Undated', 'blocked' => true]);
    $list->tasks()->create(['title' => 'Later item', 'blocked' => true, 'follow_up_on' => $today->copy()->addDay()]);
    $list->tasks()->create(['title' => 'Current item', 'blocked' => true, 'follow_up_on' => $today->toDateString()]);
    $list->tasks()->create(['title' => 'Finished item', 'blocked' => true, 'completed_at' => now()]);
    $list->tasks()->create(['title' => 'Ordinary item']);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Private item', 'blocked' => true]);
    $task = $other->tasks()->create(['title' => 'Earlier item']);
    $url = route('tasks.update', $task);
    $this->actingAs($user)->patchJson($url, [
        'title' => $task->title, 'blocked' => true, 'blocked_reason' => 'Approval',
        'follow_up_on' => $today->copy()->subDay()->toDateString(),
    ])->assertOk();
    $this->get(route('blocked'))->assertOk()
        ->assertSeeInOrder(['Earlier item', 'Approval', 'Overdue', 'Current item', 'Follow up today', 'Later item', 'Undated'])
        ->assertDontSee('Finished item')->assertDontSee('Ordinary item')->assertDontSee('Private item');
    $this->patchJson($url, ['title' => $task->title, 'blocked' => false])->assertOk();
    expect($task->refresh()->blocked_reason)->toBeNull()->and($task->follow_up_on)->toBeNull();
    $this->get(route('blocked'))->assertDontSee('Earlier item');
});

test('autosaving notes preserves blocking and completion clears it', function () {
    $user = User::factory()->create();
    $task = $user->inbox()->tasks()->create(['title' => 'Review', 'blocked' => true]);
    $entries = [['title' => 'Status', 'body' => 'Pending']];
    $url = route('tasks.update', $task);
    $this->actingAs(User::factory()->create())->patchJson($url, ['note_entries' => $entries])->assertNotFound();
    $this->actingAs($user)->patchJson($url, ['note_entries' => $entries])->assertOk();
    expect($task->refresh()->noteEntries())->toBe($entries)->and($task->blocked)->toBeTrue();
    $this->patch(route('tasks.toggle', $task))->assertRedirect();
    expect($task->refresh()->blocked)->toBeFalse();
});
