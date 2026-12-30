<?php

namespace App\Console\Terminal;

use App\Exceptions\TaskChangedException;
use App\Models\Task;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** One undo history per open parent. Only the affected fields are restored. */
final class SubtaskEdits
{
    private array $history = [];

    public function __construct(private Task $parent, private User $user, private TaskBoard $board) {}

    public function insert(string $title, ?Task $anchor, bool $above = false): Task
    {
        return $this->apply(function () use ($title, $anchor, $above) {
            $children = $this->parent->subtasks;
            $offset = $above ? 0 : $children->count();
            if ($anchor) {
                $index = $children->search(fn ($item) => $item->is($anchor));
                if ($index === false) {
                    throw new TaskChangedException('Selected subtask no longer available.');
                }
                $offset = $above ? $index : $index + 1;
            }
            $task = $this->board->addSubtask($this->parent, $title);
            $order = $children->all();
            array_splice($order, $offset, 0, [$task]);
            $original = $this->positions($order);

            return [$task, function () use ($task, $original) {
                if ($task->subtasks()->exists()) {
                    throw new TaskChangedException('Cannot undo creation of a task with children.');
                }
                $task->fresh()->delete();
                $this->restorePositions($original);
            }];
        });
    }

    public function move(Task $child, int $step): void
    {
        $order = $this->parent->subtasks->all();
        $from = $this->parent->subtasks->search(fn ($item) => $item->is($child));
        if ($from === false || ! isset($order[$from + $step])) {
            return;
        }
        $this->apply(function () use ($child, $order, $from, $step) {
            [$order[$from], $order[$from + $step]] = [$order[$from + $step], $order[$from]];
            $original = $this->positions($order);

            return [$child, fn () => $this->restorePositions($original)];
        });
    }

    private function positions(array $order): array
    {
        $original = [];
        foreach ($order as $index => $task) {
            if ($task->position !== $index) {
                $original[$task->id] = $task->position;
                $task->update(['position' => $index]);
            }
        }

        return $original;
    }

    private function restorePositions(array $positions): void
    {
        foreach ($positions as $id => $position) {
            $this->parent->subtasks()->whereKey($id)->update(['position' => $position]);
        }
    }

    public function rename(Task $child, string $title): void
    {
        $this->apply(function () use ($child, $title) {
            $this->board->renameSubtask($this->parent, $child, $title);

            return [$child, fn () => $child->fresh()->update(['title' => $child->title])];
        });
    }

    public function toggle(Task $child): void
    {
        $this->apply(function () use ($child) {
            $before = $child->completionState();
            $this->board->toggleSubtask($this->parent, $child);

            return [$child, fn () => $child->fresh()->restoreCompletion($before)];
        });
    }

    public function dismiss(Task $child, bool $confirmed): void
    {
        $this->apply(function () use ($child, $confirmed) {
            $task = $child->currentForUpdate($this->user, allowCompleted: true);
            if ($task->parent_id !== $this->parent->id || (! $confirmed && $task->subtasks()->exists())) {
                throw new TaskChangedException('Review the subtask and its children first.');
            }
            $ids = $task->dismiss();
            $deleted = $task->getRawOriginal('deleted_at');

            return [$child, function () use ($task, $ids, $deleted) {
                $trashed = $this->parent->subtasks()->onlyTrashed()->whereKey($task->id)->lockForUpdate()->first();
                if (! $trashed || $trashed->getRawOriginal('deleted_at') !== $deleted) {
                    throw new TaskChangedException('Dismissed subtask changed elsewhere.');
                }
                $trashed->undismiss($ids);
            }];
        });
    }

    private function apply(Closure $edit): Task
    {
        [$task, $undo, $expected] = DB::transaction(function () use ($edit) {
            $this->check($this->snapshot());
            [$task, $undo] = $edit();
            $this->parent->load('subtasks');

            return [$task, $undo, $this->snapshot()];
        });
        $this->history[] = [$task->id, $undo, $expected];

        return $task;
    }

    public function undo(): ?int
    {
        if (! $this->history) {
            return null;
        }
        [$id, $undo, $expected] = $this->history[array_key_last($this->history)];
        DB::transaction(function () use ($undo, $expected) {
            $this->check($expected);
            $undo();
            $this->parent->load('subtasks');
        });
        array_pop($this->history);

        return $id;
    }

    private function check(string $expected): void
    {
        $this->parent->currentForUpdate($this->user);
        $this->parent->setRelation('subtasks', $this->parent->subtasks()->lockForUpdate()->get());
        if ($expected !== $this->snapshot()) {
            throw new TaskChangedException('Subtasks changed. Reopen the inspector to review.');
        }
    }

    private function snapshot(): string
    {
        $rows = $this->parent->subtasks->map(fn (Task $task) => array_diff_key($task->getRawOriginal(), ['updated_at' => true]));

        return hash('sha256', serialize($rows->all()));
    }
}
