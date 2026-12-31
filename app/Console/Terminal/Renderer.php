<?php

namespace App\Console\Terminal;

use App\Models\TodoList;
use Illuminate\Support\Collection;
use Laravel\Prompts\Terminal;

class Renderer
{
    public function __construct(private Terminal $terminal) {}

    public function render(?TodoList $list, Collection $rows, int $cursor, string $message, bool $archive = false): string
    {
        $projects = ! $list;
        $section = $list?->system_key ?? 'projects';
        $title = $list?->name ?? ($archive ? 'Projects · Archive' : 'Projects');
        if ($list && ! $list->system_key) {
            $title = 'Projects / '.$title;
        }
        $actions = [$projects ? KeyBindings::ADD : KeyBindings::INSERT => $projects ? 'New project' : 'Add task'];
        if ($projects) {
            $actions = $archive ? ['Z' => 'Active'] : $actions + ['Z' => 'Archived'];
            if ($rows->isNotEmpty()) {
                $actions['z'] = $archive ? 'Restore' : 'Archive';
            }
        }
        if ($rows->isNotEmpty()) {
            $actions += $projects ? ['Enter' => $archive ? 'Inspect' : 'Open'] : ['l' => 'List', 's' => 'Schedule', 'x' => 'Complete', KeyBindings::COPY => 'Copy'];
        }
        if ($list?->system_key && $rows->count() > 1) {
            $actions['J/K'] = 'Move';
        }
        $actions += ['g' => 'Go to', KeyBindings::AGENT => 'AI', KeyBindings::REMINDERS => 'Reminders', '?' => 'Help', 'q' => 'Quit'];

        return $this->screen($title, $rows, $cursor, $message, $actions, $list ? 'No open tasks' : ($archive ? 'No archived projects' : 'No open projects'), function ($row) use ($list) {
            if ($row instanceof TodoList) {
                return [$row->name, $row->open_project_tasks_count.' open'];
            }
            $project = $list->system_key ? $row->project?->name : null;
            $details = array_filter([
                $row->blocked ? 'Blocked' : ($row->maybe_on ? 'Maybe' : ''),
                $row->blocked || $list->system_key ? '' : $list->urgency($row),
                $row->subtasks_count ? "$row->done_count/$row->subtasks_count" : '',
                $row->remind_on,
            ]);

            return [$row->title, implode(' · ', $details), (bool) $row->remind_on, $project];
        }, section: $section);
    }

    public function screen(string $title, Collection $rows, ?int $cursor, string $message, array $footer, string $empty, callable $labelFor, ?string $section = null): string
    {
        $this->terminal->initDimensions();
        $height = max(1, $this->terminal->lines());
        $frame = new TerminalFrame(max(4, $this->terminal->cols() - 4));
        $lines = [$frame->heading($title)];
        if ($section && $height >= 8 && $frame->width >= 71) {
            $lines[] = $frame->tabs($section);
            unset($footer[KeyBindings::REMINDERS]);
        }
        if ($height >= 7 && ($cursor !== null || $height >= 10)) {
            $lines[] = $frame->rule();
        }
        if ($height >= 13 && $cursor !== null) {
            $lines[] = '';
        }
        $bottom = [];
        if ($message !== '' && ($cursor !== null || $height >= 8)) {
            $bottom[] = $frame->muted($message);
        }
        if ($height >= 8 && ($cursor !== null || $height >= 10)) {
            $bottom[] = $frame->rule();
        }
        if ($section) {
            if (isset($footer[KeyBindings::REMINDERS])) {
                $footer = [KeyBindings::REMINDERS => 'Reminders'] + $footer;
            }
            $bottom[] = $frame->shortcuts($footer);
        } else {
            foreach (array_filter($footer) as $hint) {
                $bottom[] = $frame->muted(trim($hint));
            }
        }
        $header = count($lines);
        $capacity = max(1, $height - $header - count($bottom));
        $start = max(0, ($cursor ?? 0) - $capacity + 1);
        foreach ($rows->slice($start, $capacity) as $i => $row) {
            $label = $labelFor($row);
            [$text,$detail,$reminder,$project] = array_pad((array) $label, 4, null);
            $lines[] = $frame->row($text, $i === $cursor, $detail ?? '', (bool) $reminder, str_starts_with($text, '[x] '), $project);
        }
        if ($rows->isEmpty()) {
            $lines[] = $frame->muted('  '.$empty);
        }
        $lines = array_pad($lines, max(0, $height - count($bottom)), '');
        $lines = array_slice([...$lines, ...$bottom], 0, $height);

        $this->selectedLine = $header + ($cursor ?? 0) - $start + 1;

        return "\033[?25l\033[H\033[2J  ".implode("\r\n  ", $lines);
    }

    private int $selectedLine = 1;

    public function inputLine(string $text, int $cursor, string $error): void
    {
        $width = max(2, $this->terminal->cols() - 10);
        $left = TaskShell::clean(mb_substr($text, 0, $cursor));
        $right = TaskShell::clean(mb_substr($text, $cursor));
        while (mb_strwidth($left) >= $width) {
            $left = mb_substr($left, 1);
        }
        $visible = mb_strimwidth($left.$right, 0, $width);
        $column = 9 + mb_strwidth($left);
        $row = max(1, $this->selectedLine);
        if ($error !== '') {
            echo "\033[".$this->terminal->lines().";1H\033[K".$this->clean($error);
        }
        echo "\033[{$row};1H\033[K  \033[1;35m▎\033[0m [ ] ".$visible."\033[{$row};{$column}H";
    }

    public function wrapWidth(): int
    {
        $this->terminal->initDimensions();

        return max(4, $this->terminal->cols() - 7);
    }

    public function wrap(string $text, ?int $width = null): Collection
    {
        $width ??= $this->wrapWidth();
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

    public function confirmDismissKey(callable $read): bool
    {
        echo "\r\033[K  d · press d again to dismiss, Esc to cancel";

        return $read() === 'd';
    }

    public function ask(string $label, string $hint = 'blank cancels'): string
    {
        $frame = new TerminalFrame(max(4, $this->terminal->cols() - 4));
        echo "\033[?25h\r\033[K  ",$frame->prompt($label, $hint);

        return trim((string) fgets(STDIN));
    }
}
