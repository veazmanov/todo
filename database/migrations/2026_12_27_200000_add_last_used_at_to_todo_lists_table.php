<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('todo_lists', fn (Blueprint $table) => $table->timestamp('last_used_at')->nullable());

        // Start from the latest task activity in each project.
        DB::table('todo_lists')->whereNull('system_key')->update([
            'last_used_at' => DB::raw('COALESCE((SELECT MAX(tasks.updated_at) FROM tasks WHERE tasks.project_id = todo_lists.id), todo_lists.updated_at)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('todo_lists', fn (Blueprint $table) => $table->dropColumn('last_used_at'));
    }
};
