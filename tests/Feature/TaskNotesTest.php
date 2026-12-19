<?php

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
