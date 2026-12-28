<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->softDeletes());
    }

    /**
     * Dismissed tasks are removed for good, or they would reappear.
     */
    public function down(): void
    {
        DB::table('tasks')->whereNotNull('deleted_at')->delete();
        Schema::table('tasks', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
