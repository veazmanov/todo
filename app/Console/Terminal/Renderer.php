<?php

namespace App\Console\Terminal;

use App\Models\TodoList;
use Illuminate\Support\Collection;
use Laravel\Prompts\Terminal;

class Renderer
{
    public function __construct(private Terminal $terminal) {}

    public function render(?TodoList $list, Collection $rows, int $cursor, string $message): string
    {
        $this->terminal->initDimensions();
        $height = max(1, $this->terminal->lines() - 7);
        $start = max(0, $cursor - $height + 1);
        $title = $list?->name ?? 'Projects';
        $position = $rows->isEmpty() ? 0 : $cursor + 1;
        $lines = [
            "\033[1;36m".$this->clean(" TODO   /   $title    $position/{$rows->count()}")."\033[0m",
            $this->clean(KeyBindings::navigation()),
            '',
        ];
        foreach ($rows->slice($start, $height) as $i => $row) {
            if ($row instanceof TodoList) {
                $label = "$row->name  ($row->open_project_tasks_count)";
            } else {
                $context = $list->system_key ? $row->project?->name : $list->urgency($row);
                $label = ($row->blocked ? '[blocked] ' : '').($row->maybe_on ? '[maybe] ' : '').$row->title;
                $label .= $row->subtasks_count ? "  $row->done_count/$row->subtasks_count" : '';
                $label .= $context ? "   · $context" : '';
            }
            $lines[] = $i === $cursor ? "\033[7m".$this->clean(' > '.$label.' ')."\033[0m" : $this->clean('   '.$label);
        }
        if ($rows->isEmpty()) {
            $lines[] = $list ? ' No open tasks' : ' No open projects';
        }
        $lines[] = '';
        $lines[] = $this->clean(KeyBindings::actions(projects: $list === null));
        if ($list) {
            $lines[] = $this->clean(KeyBindings::moves((bool) $rows->get($cursor)?->project_id));
        }
        $lines[] = $this->clean(' '.$message);

        return "\033[?25l\033[H\033[2J".implode("\n", $lines);
    }

    public function clean(string $value): string
    {
        return mb_strimwidth(preg_replace('/\p{Cc}/u', ' ', $value) ?? '', 0, max(2, $this->terminal->cols() - 1), '…');
    }

    public function ask(string $label): string
    {
        echo "\033[?25h\r\033[K", $label, ' (blank cancels): ';

        return trim((string) fgets(STDIN));
    }
}
