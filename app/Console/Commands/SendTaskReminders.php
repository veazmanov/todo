<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Notifications\TaskReminder;
use Illuminate\Console\Command;
use Throwable;

class SendTaskReminders extends Command
{
    protected $signature = 'tasks:remind';

    protected $description = 'Email due task reminders to their verified owners';

    public function handle(): int
    {
        $now = now(Task::TIMEZONE);
        $cutoff = $now->hour < 9 ? $now->copy()->subDay() : $now;
        $tasks = Task::due()->where('remind_on', '<=', $cutoff->toDateString())
            ->where('email_reminder', true)->whereNull('reminder_sent_at')
            ->with('list.user')->lazyById(100);

        $failed = false;
        foreach ($tasks as $task) {
            $owner = $task->list->user;
            if (! $owner->email_verified_at) {
                continue;
            }

            try {
                $owner->notify(new TaskReminder($task));
                Task::whereKey($task->id)->where('remind_on', $task->remind_on)
                    ->update(['reminder_sent_at' => now()]);
            } catch (Throwable $exception) {
                report($exception);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
