<?php

namespace App\Console\Terminal;

use App\Models\CommonplaceEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommonplaceBook
{
    public const TIMEZONE = 'Europe/Amsterdam';

    public function __construct(private User $user) {}

    public function entries(string $query = '', bool $today = false): Collection
    {
        $entries = $this->user->commonplaceEntries()->latest('id');
        if ($today) {
            $start = now(self::TIMEZONE)->startOfDay();
            $entries->where('created_at', '>=', $start->copy()->setTimezone(config('app.timezone')))
                ->where('created_at', '<', $start->addDay()->setTimezone(config('app.timezone')));
        }

        $rows = $entries->get();
        if ($query === '') {
            return $rows;
        }

        return $rows->filter(fn ($entry) => mb_stripos(implode("\n", [
            $entry->body, $entry->author, $entry->source, $entry->commentary, ...($entry->tags ?? []),
        ]), $query) !== false)->values();
    }

    public function save(array $fields, ?CommonplaceEntry $shown = null): CommonplaceEntry
    {
        $data = Validator::make($fields, [
            'kind' => [$shown ? 'sometimes' : 'required', 'in:thought,quotation,excerpt'],
            'body' => [$shown ? 'sometimes' : 'required', 'filled', 'string', 'max:50000'],
            'author' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'commentary' => 'nullable|string|max:20000',
            'tags' => 'array|list|max:30',
            'tags.*' => 'required|string|distinct:ignore_case|max:60',
        ])->validate();

        if (! $shown) {
            return $this->user->commonplaceEntries()->create($data)->refresh();
        }

        return DB::transaction(function () use ($data, $shown) {
            $entry = $this->user->commonplaceEntries()->lockForUpdate()->find($shown->id);
            if (! $entry || $entry->getRawOriginal() !== $shown->getRawOriginal()) {
                throw ValidationException::withMessages(['body' => 'Entry changed or unavailable. Refresh before editing.']);
            }
            $entry->update($data);

            return $entry;
        });
    }
}
