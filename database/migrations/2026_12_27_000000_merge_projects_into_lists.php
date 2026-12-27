<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lists and converted tasks become one concept: a project is a list
     * without a system key. Tasks remember their project while planned.
     */
    public function up(): void
    {
        Schema::table('todo_lists', function (Blueprint $table) {
            $table->text('goal')->nullable();
            $table->text('url')->nullable();
            $table->json('note_entries')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('finished_at')->nullable();
        });
        // No foreign key: adding one makes SQLite rebuild the populated tasks table.
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->boolean('is_next_step')->default(false);
        });

        DB::transaction(function () {
            DB::table('tasks')
                ->whereIn('todo_list_id', DB::table('todo_lists')->whereNull('system_key')->select('id'))
                ->update(['project_id' => DB::raw('todo_list_id')]);

            $this->convertPlannedProjects();
            $this->demoteRemainingProjects();
        });
    }

    /**
     * Columns are removed, but converted projects stay lists.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id']);
            $table->dropColumn(['project_id', 'is_next_step']);
        });
        Schema::table('todo_lists', function (Blueprint $table) {
            $table->dropColumn(['goal', 'url', 'note_entries', 'is_active', 'finished_at']);
        });
    }

    /** Open projects in Inbox, Today, This Week or Someday become lists. */
    private function convertPlannedProjects(): void
    {
        $projects = DB::table('tasks')->join('todo_lists', 'todo_lists.id', '=', 'tasks.todo_list_id')
            ->where('tasks.is_project', true)->whereNull('tasks.parent_id')->whereNull('tasks.completed_at')
            ->whereNotNull('todo_lists.system_key')
            ->orderBy('tasks.id')
            ->get(['tasks.*', 'todo_lists.user_id', 'todo_lists.system_key']);

        foreach ($projects as $project) {
            $notes = $this->notes($project);
            if ($project->blocked) {
                $notes[] = ['title' => 'Blocked', 'body' => trim($project->blocked_reason.' '.$project->follow_up_on)];
            }
            if ($project->remind_on) {
                $notes[] = ['title' => 'Reminder', 'body' => $project->remind_on];
            }
            $scheduled = $project->remind_on && substr($project->remind_on, 0, 10) > now('Europe/Amsterdam')->toDateString();
            $listId = DB::table('todo_lists')->insertGetId([
                'user_id' => $project->user_id,
                'name' => $project->title,
                'goal' => $project->goal,
                'url' => $project->url,
                'note_entries' => json_encode($notes),
                'is_active' => $project->system_key !== 'someday' && ! $scheduled,
                'position' => (DB::table('todo_lists')->where('user_id', $project->user_id)->max('position') ?? -1) + 1,
                'created_at' => $project->created_at,
                'updated_at' => $project->updated_at,
            ]);

            $parents = [$project->id];
            while ($parents) {
                $children = DB::table('tasks')->whereIn('parent_id', $parents)->pluck('id')->all();
                DB::table('tasks')->whereIn('id', $children)->update(['todo_list_id' => $listId, 'project_id' => $listId]);
                $parents = $children;
            }
            DB::table('tasks')->where('parent_id', $project->id)->update(['parent_id' => null]);
            DB::table('tasks')->where('id', $project->id)->delete();
        }
    }

    /** Nested, finished and in-list projects stay tasks; their goal becomes a note. */
    private function demoteRemainingProjects(): void
    {
        foreach (DB::table('tasks')->where('is_project', true)->get() as $task) {
            $values = ['is_project' => false];
            if ($task->goal) {
                $values['note_entries'] = json_encode([['title' => 'Goal', 'body' => $task->goal], ...$this->notes($task)]);
                $values['notes'] = null;
            }
            DB::table('tasks')->where('id', $task->id)->update($values);
        }
    }

    /** @return list<array{title: string, body: string|null}> */
    private function notes(object $task): array
    {
        if ($task->note_entries !== null) {
            return json_decode($task->note_entries, true);
        }

        return $task->notes === null ? [] : [['title' => 'Notes', 'body' => $task->notes]];
    }
};
