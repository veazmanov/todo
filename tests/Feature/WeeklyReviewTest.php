<?php

use App\Models\User;

test('the weekly review is private and surfaces recent wins and projects needing a next step', function () {
    $user = User::factory()->create();
    $list = $user->todoLists()->create(['name' => 'Studio']);
    $list->tasks()->create(['title' => 'Recent win', 'completed_at' => now()->subDay()]);
    $list->tasks()->create(['title' => 'Old win', 'completed_at' => now()->subDays(8)]);
    $list->tasks()->create(['title' => 'Secret plan', 'remind_on' => now()->addWeek()->toDateString()]);
    $list->tasks()->create(['title' => 'Reconsider'])->forceFill(['updated_at' => now()->subDays(31)])->save();
    $project = $list->tasks()->create(['title' => 'Choose next step']);
    $project->forceFill(['is_project' => true])->save();
    $user->inbox()->tasks()->create(['title' => 'Sort me']);
    User::factory()->create()->inbox()->tasks()->create(['title' => 'Private']);
    $this->get('/review')->assertRedirect(route('login'));
    $this->actingAs($user)->get('/review')->assertOk()->assertSee('Recent win')->assertSee('Choose next step')
        ->assertSee('Sort me')->assertSee('Reconsider')->assertDontSee('Secret plan')->assertDontSee('Old win')->assertDontSee('Private');
    $list->tasks()->create(['title' => 'Next step', 'parent_id' => $project->id]);
    $this->get('/review')->assertOk()->assertDontSee('Choose next step');
});
