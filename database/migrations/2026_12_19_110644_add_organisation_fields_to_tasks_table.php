<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->json('tags')->nullable();
            $table->date('remind_on')->nullable()->index();
            $table->boolean('email_reminder')->default(false);
            $table->timestamp('reminder_sent_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['remind_on']);
            $table->dropColumn(['tags', 'remind_on', 'email_reminder', 'reminder_sent_at']);
        });
    }
};
