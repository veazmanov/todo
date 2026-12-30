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
        $footer = [KeyBindings::actions(projects: $list === null)];
        if ($list) {
            $footer[] = KeyBindings::moves((bool) $rows->get($cursor)?->project_id);
        }

        return $this->screen($list?->name ?? 'Projects', $rows, $cursor, $message, $footer, $list ? 'No open tasks' : 'No open projects', function ($row) use ($list) {
            if ($row instanceof TodoList) {
                $label = "$row->name  ($row->open_project_tasks_count)";
            } else {
                $context = $list->system_key ? $row->project?->name : $list->urgency($row);
                $label = ($row->blocked ? '[blocked] ' : '').($row->maybe_on ? '[if time permits] ' : '').$row->title;
                $label .= $row->subtasks_count ? "  $row->done_count/$row->subtasks_count" : '';
                $label .= $context ? "   · $context" : '';
            }

            return $label;
        });
    }

    public function screen(string $title, Collection $rows, int $cursor, string $message, array $footer, string $empty, callable $labelFor, bool $ideas = false): string
    {
        $this->terminal->initDimensions();
        $height = max(1, $this->terminal->lines() - 7);
        $start = max(0, $cursor - $height + 1);
        $position = $rows->isEmpty() ? 0 : $cursor + 1;
        $lines = [
            "\033[1;36m".$this->clean(" TODO   /   $title    $position/{$rows->count()}")."\033[0m",
            $this->clean(KeyBindings::navigation($ideas)),
            '',
        ];
        foreach ($rows->slice($start, $height) as $i => $row) {
            $label = $labelFor($row);
            $lines[] = $i === $cursor ? "\033[7m".$this->clean(' > '.$label.' ')."\033[0m" : $this->clean('   '.$label);
        }
        if ($rows->isEmpty()) {
            $lines[] = ' '.$empty;
        }
        $lines[] = '';
        foreach ($footer as $line) {
            $lines[] = $this->clean($line);
        }
        $lines[] = $this->clean(' '.($message !== '' ? $message : '/ Search   : Commands'));

        return "\033[?25l\033[H\033[2J".implode("\n", $lines);
    }

    public function wrap(string $text): Collection
    {
        $this->terminal->initDimensions();
        $width = max(4, $this->terminal->cols() - 6);
        $lines = collect();
        foreach (explode("\n", $text) as $paragraph) {
            while (mb_strwidth($paragraph) > $width) {
                $line = mb_strimwidth($paragraph, 0, $width);
                $break = mb_strrpos($line, ' ') ?: mb_strlen($line);
                $lines->push(mb_substr($paragraph, 0, $break));
                $paragraph = ltrim(mb_substr($paragraph, $break));
            }
            $lines->push($paragraph);
        }

        return $lines;
    }

    public function clean(string $value): string
    {
        return mb_strimwidth(preg_replace('/\p{Cc}/u', ' ', $value) ?? '', 0, max(2, $this->terminal->cols() - 1), '…');
    }

    public function ask(string $label, string $hint = 'blank cancels'): string
    {
        echo "\033[?25h\r\033[K", $label, " ($hint): ";

        return trim((string) fgets(STDIN));
    }
}
