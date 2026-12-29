<?php

use App\Enums\PlanningDestination;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('converting a task creates a project with its subtasks, goal and searchable notes', function () {
    $user = User::factory()->create();
    $list = $user->inbox();
    $task = $list->tasks()->create(['title' => 'Launch', 'notes' => 'Checklist']);
    $step = $list->tasks()->create(['title' => 'Draft copy', 'parent_id' => $task->id]);
    $leaf = $list->tasks()->create(['title' => 'Find quotes', 'parent_id' => $step->id]);
    $response = $this->actingAs($user)->patchJson(route('tasks.update', $task), [
        'title' => 'Launch', 'convert' => true, 'goal' => 'Ship by Friday',
    ])->assertOk();
    $project = $user->todoLists()->projects()->sole();
    $response->assertJson(['redirect' => route('lists.show', $project)]);
    expect($task->fresh())->toBeNull()
        ->and($step->refresh()->parent_id)->toBeNull()
        ->and($step->project_id)->toBe($project->id)
        ->and($leaf->refresh()->parent_id)->toBe($step->id)
        ->and($leaf->project_id)->toBe($project->id);
    $this->get($project->pageUrl())->assertOk()->assertSeeInOrder(['Launch', 'Ship by Friday', 'Draft copy', 'Checklist']);
    $this->get('/search?q=Friday')->assertSee('Project · Launch');
    $this->patchJson(route('lists.update', $project), ['goal' => 'Deliver', 'is_active' => false])->assertOk()->assertJson(['saved' => true]);
    expect($project->refresh()->goal)->toBe('Deliver')->and($project->name)->toBe('Launch');
});

test('Today shows active projects with their next step', function () {
    $user = User::factory()->create();
    foreach (['Garden' => [], 'Attic' => ['is_active' => false], 'Porch' => ['finished_at' => now()]] as $name => $state) {
        $projects[$name] = $user->todoLists()->create(['name' => $name] + $state);
        $projects[$name]->tasks()->create(['title' => "Sweep $name"]);
    }
    $other = User::factory()->create()->todoLists()->create(['name' => 'Private']);
    $this->actingAs($user)->get('/today')->assertOk()
        ->assertSeeInOrder(['>For sure</h2>', '>If time permits</h2>', 'id="projects-heading"', 'Garden', 'Next step', 'Sweep Garden'], false)
        ->assertDontSee('Sweep Attic')->assertDontSee('Sweep Porch')->assertDontSee($other->name);
    $this->patch(route('tasks.toggle', $projects['Garden']->tasks()->sole()), ['return_to' => 'today'])->assertRedirect('/today');
    $this->get('/today')->assertSee('Add a next step');
});

test('a project lists planned tasks first, then manual order, with blocked tasks last', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $make = fn (TodoList $list, string $title, int $position, array $extra = []) => $list->tasks()
        ->create(['title' => $title, 'position' => $position, 'project_id' => $project->id] + $extra);
    $make($project, 'Stuck', 0, ['blocked' => true]);
    $later = $make($project, 'Later', 1);
    $sooner = $make($project, 'Sooner', 2);
    $make($user->planningList(PlanningDestination::ThisWeek), 'Week job', 0);
    $today = $make($user->planningList(PlanningDestination::Today), 'Now job', 5);
    $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Unrelated']);

    $titles = fn () => $this->get($project->pageUrl())->assertOk()->viewData('openTasks')->pluck('title')->all();
    $this->actingAs($user);
    expect($titles())->toBe(['Now job', 'Week job', 'Later', 'Sooner', 'Stuck'])
        ->and($project->fresh()->nextStep()->id)->toBe($today->id);

    $order = route('tasks.order', [$project, 'in_project' => $project->id]);
    $this->patchJson($order, ['ids' => [$sooner->id, $later->id]])->assertNoContent();
    expect($titles())->toBe(['Now job', 'Week job', 'Sooner', 'Later', 'Stuck']);
    $this->patchJson($order, ['ids' => [$today->id]])->assertConflict();
});

test('one pinned next step replaces the last and clears when done', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    [$first, $second, $third] = collect(['First', 'Second', 'Third'])
        ->map(fn ($title, $position) => $project->tasks()->create(compact('title', 'position')))->all();
    $this->actingAs($user)->patch(route('tasks.next-step', $second))->assertRedirect($project->pageUrl());
    $this->patch(route('tasks.next-step', $third));
    expect($project->projectTasks()->where('is_next_step', true)->sole()->id)->toBe($third->id);
    $this->get('/today')->assertSee('Mark Third done');
    $this->patch(route('tasks.toggle', $third));
    $this->get('/today')->assertSee('Mark First done');
    $loose = $user->inbox()->tasks()->create(['title' => 'Loose']);
    $this->patch(route('tasks.next-step', $loose))->assertConflict();
    $this->actingAs(User::factory()->create())->patch(route('tasks.next-step', $first))->assertNotFound();
});

test('a task keeps its project while planned and returns to it when unplanned', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $week = $user->planningList(PlanningDestination::ThisWeek);
    $task = $week->tasks()->create(['title' => 'Buy soil']);
    $child = $week->tasks()->create(['title' => 'Measure bed', 'parent_id' => $task->id]);

    $this->actingAs($user)->patch(route('tasks.project', $task), ['project_id' => $project->id])->assertRedirect('/this-week');
    expect($task->refresh()->todo_list_id)->toBe($week->id)
        ->and($task->project_id)->toBe($project->id)
        ->and($child->fresh()->project_id)->toBe($project->id);
    $this->get($project->pageUrl())->assertSeeInOrder(['Next step', 'Buy soil']);

    $this->patch(route('tasks.plan', $task), ['destination' => 'today', 'return_to' => 'project'])->assertRedirect($project->pageUrl());
    expect($task->refresh()->project_id)->toBe($project->id)->and($task->list->system_key)->toBe('today');
    $this->patch(route('tasks.plan', $task), ['destination' => 'inbox']);
    expect($task->refresh()->todo_list_id)->toBe($project->id)->and($child->fresh()->todo_list_id)->toBe($project->id);
    $this->patchJson(route('tasks.update', $task), [
        'title' => 'Buy soil', 'todo_list_id' => $user->inbox()->id, 'project_id' => null,
    ])->assertOk();
    expect($task->refresh()->project_id)->toBeNull()->and($task->todo_list_id)->toBe($user->inbox()->id);
});

test('new tasks can be captured into a project with or without a plan', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $this->actingAs($user);
    foreach (['today', 'inbox'] as $key) {
        $this->postJson(route('tasks.store', $user->planningList(PlanningDestination::from($key))), ['title' => $key, 'project_id' => $project->id])->assertCreated();
    }
    expect($project->openProjectTasks()->count())->toBe(2)->and($user->inbox()->tasks()->count())->toBe(0);
});

test('an unfinished Maybe returns to its project instead of the Inbox', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $task = $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Prune', 'project_id' => $project->id]);
    $task->forceFill(['maybe_on' => Task::today()])->save();
    $this->travel(1)->day();
    $this->artisan('tasks:return-maybes')->assertSuccessful();
    expect($task->refresh()->todo_list_id)->toBe($project->id);
});

test('finished projects show in Done and deleting one removes its planned tasks', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $task = $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Prune', 'project_id' => $project->id]);
    $this->actingAs($user)->patch(route('lists.finish', $project))->assertRedirect($project->pageUrl());
    $this->get('/done/today')->assertSeeInOrder(['Finished projects', 'Garden']);
    $this->delete(route('lists.destroy', $project))->assertRedirect('/today');
    expect($task->fresh())->toBeNull();
});

test('projects of other users cannot be used, finished or edited', function () {
    $user = User::factory()->create();
    $foreign = User::factory()->create()->todoLists()->create(['name' => 'Secret']);
    $task = $user->inbox()->tasks()->create(['title' => 'Mine']);
    $this->actingAs($user)->patch(route('tasks.project', $task), ['project_id' => $foreign->id])->assertNotFound();
    $this->postJson(route('tasks.store', $user->inbox()), ['title' => 'Leak', 'project_id' => $foreign->id])->assertNotFound();
    $this->patchJson(route('tasks.update', $task), ['title' => 'Mine', 'todo_list_id' => $user->inbox()->id, 'project_id' => $foreign->id])->assertNotFound();
    $this->patch(route('lists.finish', $foreign))->assertNotFound();
    $this->patchJson(route('lists.update', $foreign), ['goal' => 'Mine now'])->assertNotFound();
    expect($foreign->projectTasks()->count())->toBe(0)->and($foreign->fresh()->goal)->toBeNull();
});

test('the merge migration keeps every existing task and note', function () {
    $user = User::factory()->create();
    $today = $user->planningList(PlanningDestination::Today);
    $someday = $user->todoLists()->create(['name' => 'Someday', 'system_key' => 'someday']);
    $area = $user->todoLists()->create(['name' => 'Work']);
    $migration = require database_path('migrations/2026_12_27_000000_merge_projects_into_lists.php');
    $migration->down();
    $add = fn (int $list, string $title, array $extra = []) => DB::table('tasks')->insertGetId(
        ['todo_list_id' => $list, 'title' => $title, 'created_at' => now(), 'updated_at' => now()] + $extra);
    $launch = $add($today->id, 'Launch', ['is_project' => true, 'goal' => 'Ship', 'notes' => 'Checklist', 'url' => 'https://example.org']);
    $child = $add($today->id, 'Draft', ['parent_id' => $launch]);
    $leaf = $add($today->id, 'Quotes', ['parent_id' => $child]);
    $add($someday->id, 'Sail', ['is_project' => true]);
    $inArea = $add($area->id, 'Hire', ['is_project' => true, 'goal' => 'Two people', 'notes' => 'Budget']);
    $finished = $add($today->id, 'Old win', ['is_project' => true, 'completed_at' => now()]);
    $loose = $add($today->id, 'Loose');

    $migration->up();

    $project = $user->todoLists()->where('name', 'Launch')->sole();
    expect($project->goal)->toBe('Ship')
        ->and($project->url)->toBe('https://example.org')
        ->and($project->note_entries)->toBe([['title' => 'Notes', 'body' => 'Checklist']])
        ->and($project->is_active)->toBeTrue()
        ->and($user->todoLists()->where('name', 'Sail')->sole()->is_active)->toBeFalse();
    $tasks = Task::all()->keyBy('id');
    expect($tasks->keys()->sort()->values()->all())->toBe([$child, $leaf, $inArea, $finished, $loose])
        ->and($tasks[$child]->only('parent_id', 'project_id', 'todo_list_id'))->toBe(['parent_id' => null, 'project_id' => $project->id, 'todo_list_id' => $project->id])
        ->and($tasks[$leaf]->only('parent_id', 'project_id'))->toBe(['parent_id' => $child, 'project_id' => $project->id])
        ->and($tasks[$inArea]->project_id)->toBe($area->id)
        ->and($tasks[$inArea]->noteEntries())->toBe([['title' => 'Goal', 'body' => 'Two people'], ['title' => 'Notes', 'body' => 'Budget']])
        ->and($tasks[$finished]->isComplete())->toBeTrue()
        ->and($tasks[$loose]->project_id)->toBeNull();
});

test('an essay starts with writing steps and keeps notes', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('lists.store'), ['name' => 'On walking', 'type' => 'essay']);
    $essay = $user->todoLists()->projects()->sole();
    $this->get($essay->pageUrl())->assertOk()
        ->assertSeeInOrder(['Essay', 'On walking', 'Next step', 'Pick an angle', 'Gather sources', 'Proofread and submit', 'Add note']);
    $this->patchJson(route('lists.update', $essay), ['note_entries' => [['title' => 'Solnit', 'body' => 'Wanderlust']]])->assertOk();
    $this->get($essay->pageUrl())->assertSeeInOrder(['Solnit', 'Wanderlust']);
    $this->get('/today')->assertSeeInOrder(['On walking', 'Essay · 6 open', 'Pick an angle']);
});

test('ordinary projects start empty, can become essays and reject unknown types', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('lists.store'), ['name' => 'Garden', 'type' => 'standard']);
    $project = $user->todoLists()->projects()->sole();
    $this->patchJson(route('lists.update', $project), ['type' => 'essay'])->assertOk();
    expect($project->refresh()->isEssay())->toBeTrue()->and($project->tasks()->count())->toBe(0);
    $this->patchJson(route('lists.update', $project), ['type' => 'novel'])->assertJsonValidationErrors('type');
    $this->postJson(route('lists.store'), ['name' => 'Other', 'type' => 'novel'])->assertJsonValidationErrors('type');
});

test('Today lists the most recently opened or worked in project first', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    foreach (['Attic', 'Garden', 'Website'] as $position => $name) {
        $projects[$name] = $user->todoLists()->create(compact('name', 'position'));
        $tasks[$name] = $user->planningList(PlanningDestination::Today)->tasks()
            ->create(['title' => "Plan $name", 'project_id' => $projects[$name]->id, 'position' => $position]);
    }
    $order = fn () => $this->get('/today')->assertOk()->viewData('dashboard')->pluck('name')->all();
    $this->actingAs($user);
    expect($order())->toBe(['Attic', 'Garden', 'Website']);

    $this->travel(1)->minute();
    $this->get($projects['Garden']->pageUrl())->assertOk();
    expect($order())->toBe(['Garden', 'Attic', 'Website']);

    $this->travel(1)->minute();
    $this->patch(route('tasks.toggle', $tasks['Website']));
    expect($order())->toBe(['Website', 'Garden', 'Attic']);

    $this->travel(1)->minute();
    $this->get(route('tasks.show', $tasks['Attic']))->assertOk();
    expect($order())->toBe(['Attic', 'Website', 'Garden']);

    $this->travel(1)->minute();
    $this->patchJson(route('tasks.order', $user->planningList(PlanningDestination::Today)), ['ids' => [$tasks['Garden']->id, $tasks['Attic']->id]])->assertNoContent();
    expect($order())->toBe(['Attic', 'Website', 'Garden']);

    $this->delete(route('tasks.destroy', $tasks['Garden']));
    expect($order())->toBe(['Garden', 'Attic', 'Website']);
});

test('the midnight cleanup does not count as working in a project', function () {
    $user = User::factory()->create();
    $project = $user->todoLists()->create(['name' => 'Garden']);
    $task = $user->planningList(PlanningDestination::Today)->tasks()->create(['title' => 'Prune', 'project_id' => $project->id]);
    $task->forceFill(['maybe_on' => Task::today()])->save();
    $this->travel(1)->day();
    $this->artisan('tasks:return-maybes')->assertSuccessful();
    expect($task->refresh()->todo_list_id)->toBe($project->id)->and($project->fresh()->last_used_at)->toBeNull();
});

test('Today tucks projects beyond the four most recent behind a button', function () {
    $user = User::factory()->create();
    foreach (range(1, 4) as $number) {
        $user->todoLists()->create(['name' => "Project $number", 'position' => $number]);
    }
    $this->actingAs($user)->get('/today')->assertDontSee('Show all 4 projects');
    $user->todoLists()->create(['name' => 'Project 5', 'position' => 5]);
    $this->get('/today')->assertSee('Show all 5 projects')->assertSeeInOrder(['Project 4', 'x-show="all" x-cloak', 'Project 5'], false);
});
