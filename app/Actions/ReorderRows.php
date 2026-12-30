<?php

namespace App\Actions;

use Illuminate\Support\Collection;

final class ReorderRows
{
    /** Reuse the locked rows' slots, leaving completed and future items in place. */
    public function __invoke(Collection $rows, array $ids): void
    {
        $positions = $rows->pluck('position')->sort()->values();
        foreach ($ids as $index => $id) {
            $row = $rows[(int) $id];
            if ($row->position !== $positions[$index]) {
                $row->update(['position' => $positions[$index]]);
            }
        }
    }
}
