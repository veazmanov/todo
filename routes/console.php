<?php

use App\Enums\PlanningDestination;
use App\Models\Task;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:remind')->everyFiveMinutes()->withoutOverlapping(30);

Artisan::command('tasks:return-maybes', function () {
    $expired = Task::where('maybe_on', '<', Task::today())
        ->whereNull('completed_at')->whereNull('parent_id')
        ->whereHas('list', fn ($query) => $query->where('system_key', PlanningDestination::Today->value));

    foreach ($expired->orderBy('position')->orderBy('id')->pluck('id') as $id) {
        DB::transaction(function () use ($expired, $id) {
            // Recheck in case the task was completed or moved during rollover.
            $task = (clone $expired)->lockForUpdate()->find($id);
            $task?->moveTo($task->list->user->inbox(), $task->project);
        });
    }
});

Schedule::command('tasks:return-maybes')->everyMinute()->withoutOverlapping(10);

// Dismissed tasks stay recoverable for 30 days.
Artisan::command('tasks:purge-dismissed', function () {
    Task::onlyTrashed()->where('deleted_at', '<', now()->subDays(30))->forceDelete();
})->purpose('Permanently delete tasks dismissed over 30 days ago');

Schedule::command('backup:database')->dailyAt('03:15')->timezone(Task::TIMEZONE)->withoutOverlapping(60);
Schedule::command('tasks:purge-dismissed')->dailyAt('03:45')->timezone(Task::TIMEZONE)->withoutOverlapping(60);
