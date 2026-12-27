<?php

use App\Models\User;

test('the weekly review is private and surfaces recent wins and projects needing a next step', function () {
    $user = User::factory()->create();
    $list = $user->todoLists()->create(['name' => 'Studio']);
    $list->tasks()->create(['title' => 'Recent win', 'completed_at' => now()->subDay()]);
    $list->tasks()->create(['title' => 'Old win', 'completed_at' => now()->subDays(8)]);
    $list->tasks()->create(['title' => 'Secret plan', 'remind_on' => now()->addWeek()->toDateString()]);
    $list->tasks()->create(['title' => 'Reconsider'])->forceFill(['updated_at' => now()->subDays(31)])->save();
    $project = $user->todoLists()->create(['name' => 'Needs a plan']);
    $user->inbox()->tasks()->create(['title' => 'Sort me']);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Private']);
    $this->get('/review')->assertRedirect(route('login'));
    $this->actingAs($user)->get('/review')->assertOk()->assertSee('Recent win')->assertSeeInOrder(['id="projects"', 'Needs a plan', 'id="stale-tasks"'], false)
        ->assertSee('Sort me')->assertSee('Reconsider')->assertDontSee('Secret plan')->assertDontSee('Old win')->assertDontSee('Private');
    $project->tasks()->create(['title' => 'Next step']);
    $this->get('/review')->assertOk()->assertViewHas('sections', fn ($sections) => $sections['Projects']->isEmpty());
});
