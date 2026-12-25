<?php

use App\Models\User;
use Illuminate\Support\Carbon;

test('done pages require login', function () {
    $this->get('/done/today')->assertRedirect(route('login'));
});

test('done pages split completions at Amsterdam midnight and Monday', function () {
    // Wednesday; Amsterdam is two hours ahead of UTC.
    $this->travelTo(Carbon::parse('2026-07-15 12:00', 'Europe/Amsterdam'));
    $user = User::factory()->create();
    $list = $user->todoLists()->create(['name' => 'Studio']);
    $project = $list->tasks()->create(['title' => 'Launch party']);
    foreach ([
        'Just after midnight' => '2026-07-15 00:01',
        'Late last night' => '2026-07-14 23:59',
        'Monday start' => '2026-07-13 00:01',
        'Sunday night' => '2026-07-12 23:59',
    ] as $title => $time) {
        $list->tasks()->create(['title' => $title, 'completed_at' => Carbon::parse($time, 'Europe/Amsterdam')->utc()]);
    }
    $list->tasks()->create(['title' => 'Send invites', 'parent_id' => $project->id, 'completed_at' => now()->utc()]);
    $list->tasks()->create(['title' => 'Still open']);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Private win', 'completed_at' => now()->utc()]);

    $this->actingAs($user)->get('/done/today')->assertOk()
        ->assertSeeInOrder(['Send invites', '00:01', 'Just after midnight'])->assertSee('Launch party')
        ->assertDontSee('Late last night')->assertDontSee('Still open')->assertDontSee('Private win');
    $this->get('/done/this-week')->assertOk()
        ->assertSeeInOrder(['Wednesday, 15 July', 'Just after midnight', 'Tuesday, 14 July', 'Late last night', 'Monday, 13 July', 'Monday start'])
        ->assertDontSee('Sunday night')->assertDontSee('Still open')->assertDontSee('Private win');
});

test('ticking a task adds it to done today and reopening removes it', function () {
    $user = User::factory()->create();
    $task = $user->inbox()->tasks()->create(['title' => 'Water plants']);
    $this->actingAs($user)->get('/done/today')->assertSee('Nothing completed yet');
    $this->patch(route('tasks.toggle', $task));
    $this->get('/done/today')->assertSee('Water plants');
    $this->patch(route('tasks.toggle', $task));
    $this->get('/done/today')->assertDontSee('Water plants');
});
