<?php

namespace App\Console\Terminal;

use App\Actions\CreateTask;
use App\Models\Idea;
use App\Models\Task;
use App\Models\TodoList;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class IdeaBoard
{
    public function __construct(private User $user, private CreateTask $create = new CreateTask) {}

    public function rows(bool $archived = false, string $search = ''): Collection
    {
        $query = $this->user->ideas()->with('project')->latest('id');
        $ideas = $archived ? $query->whereNotNull('archived_at')->get() : $query->whereNull('archived_at')->get();

        if ($search === '') {
            return $ideas;
        }

        return $ideas->filter(fn (Idea $idea) => mb_stripos(implode("\n", [
            $idea->title, $idea->notes, $idea->project?->name, ...($idea->tags ?? []),
        ]), $search) !== false)->values();
    }

    public function projects(): Collection
    {
        return $this->user->todoLists()->projects()->whereNull('finished_at')->orderBy('name')->get();
    }

    public function add(string $title): Idea
    {
        return $this->user->ideas()->create($this->validate(['title' => trim($title)]))->refresh();
    }

    public function edit(Idea $shown, array $fields): void
    {
        $fields = $this->validate($fields);
        $this->change($shown, fn (Idea $idea) => $idea->fill($fields));
    }

    private function validate(array $fields): array
    {
        return Validator::make($fields, [
            'title' => 'sometimes|required|string|max:255',
            'notes' => 'nullable|string|max:20000',
            'tags' => 'array|list|max:30',
            'tags.*' => 'required|string|distinct:ignore_case|max:60',
        ])->validate();
    }

    private function project(int $id): TodoList
    {
        return $this->user->todoLists()->projects()->whereNull('finished_at')->find($id)
            ?? throw ValidationException::withMessages(['project' => 'Project unavailable. Choose another project.']);
    }

    public function link(Idea $shown, ?int $projectId): void
    {
        $this->change($shown, function (Idea $idea) use ($projectId) {
            $idea->project()->associate($projectId === null ? null : $this->project($projectId));
        });
    }

    public function archive(Idea $shown): void
    {
        $this->change($shown, function (Idea $idea) {
            $idea->archived_at = $idea->archived_at ? null : now();
        });
    }

    public function promote(Idea $shown, bool $asProject): Task|TodoList
    {
        return $this->change($shown, function (Idea $idea) use ($asProject) {
            if ($idea->archived_at) {
                throw ValidationException::withMessages(['idea' => 'Restore this idea before promoting it.']);
            }

            $notes = $idea->notes === null || $idea->notes === '' ? [] : [['title' => 'Notes', 'body' => $idea->notes]];
            $idea->archived_at = now();
            if ($asProject) {
                $project = $this->user->todoLists()->create([
                    'name' => $idea->title,
                    'position' => ($this->user->todoLists()->max('position') ?? -1) + 1,
                    'note_entries' => $notes,
                ]);
                $idea->project()->associate($project);

                return $project;
            }

            $list = $idea->project_id ? $this->project($idea->project_id) : $this->user->inbox();

            return ($this->create)($list, ['title' => $idea->title, 'note_entries' => $notes, 'tags' => $idea->tags ?? []]);
        });
    }

    private function change(Idea $shown, callable $update): mixed
    {
        return DB::transaction(function () use ($shown, $update) {
            $idea = $this->user->ideas()->lockForUpdate()->findOrFail($shown->id);
            if ($shown->getRawOriginal() !== $idea->getRawOriginal()) {
                throw ValidationException::withMessages(['idea' => 'Idea changed elsewhere. Review it and retry.']);
            }
            $result = $update($idea);
            $idea->save();

            return $result;
        });
    }
}
