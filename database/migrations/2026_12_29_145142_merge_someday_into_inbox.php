<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('todo_lists')->where('system_key', 'someday')->get() as $source) {
                $inbox = DB::table('todo_lists')->where('user_id', $source->user_id)->where('system_key', 'inbox')->first();
                if (! $inbox) {
                    DB::table('todo_lists')->where('id', $source->id)->update(['system_key' => 'inbox', 'name' => 'Inbox']);

                    continue;
                }

                // Include completed and soft-deleted tasks. Only top-level positions share the Inbox order.
                $offset = (DB::table('tasks')->where('todo_list_id', $inbox->id)->whereNull('parent_id')->max('position') ?? -1) + 1;
                $tasks = DB::table('tasks')->where('todo_list_id', $source->id);
                (clone $tasks)->whereNull('parent_id')->increment('position', $offset);
                $tasks->update(['todo_list_id' => $inbox->id]);
                DB::table('todo_lists')->where('id', $source->id)->delete();
            }
        });
    }

    public function down(): void
    {
        // The original list cannot be inferred after further moves. Restore the pre-merge backup instead.
        throw new RuntimeException('Restore the pre-merge backup to separate Someday from Inbox.');
    }
};
