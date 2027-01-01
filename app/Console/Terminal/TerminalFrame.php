<?php

namespace App\Console\Terminal;

use App\Models\Task;

final class TerminalFrame
{
    private const ACCENT = '1;38;2;193;173;255';

    private const MUTED = '38;2;152;162;190';

    private const RULE = '38;2;74;80;106';

    private const SELECTED = '48;2;51;49;78;38;2;238;235;255';

    private const AMBER = '38;2;242;193;121';

    private const GREEN = '38;2;151;211;175';

    public function __construct(public readonly int $width) {}

    private function paint(string $style, string $text): string
    {
        return "\033[{$style}m".$text."\033[0m";
    }

    private function fit(string $text, int $width): string
    {
        return mb_strimwidth(TaskShell::clean($text), 0, max(0, $width), '…');
    }

    public function heading(string $title): string
    {
        $date = $this->width >= 40 ? now(Task::TIMEZONE)->format('D j M') : '';
        $brand = $this->width >= 22 ? 'todo  /  ' : '';
        $title = $this->fit($title, $this->width - strlen($brand.$date) - 2);
        $gap = max(0, $this->width - mb_strwidth($brand.$title.$date));

        return ($brand ? $this->paint(self::ACCENT, 'todo').$this->paint(self::RULE, '  /  ') : '')
            .$this->paint('1', $title).str_repeat(' ', $gap).$this->paint(self::MUTED, $date);
    }

    public function tabs(string $section): string
    {
        $tabs = ['today' => 'Today', 'inbox' => 'Inbox', 'this-week' => 'Week', 'projects' => 'Projects', 'someday' => 'Someday', 'ideas' => 'Ideas'];
        $keys = [];
        foreach (KeyBindings::VIEWS as $key => $view) {
            $keys[is_string($view) ? $view : $view->value] = $key;
        }
        $tabs['reminders'] = 'Reminders';
        $keys['reminders'] = KeyBindings::REMINDERS;
        $labels = [];
        foreach ($tabs as $id => $label) {
            $style = $id === $section ? self::ACCENT : self::MUTED;
            $labels[] = ($id === $section ? $this->paint($style, '• ') : '')
                .$this->paint('1;4;38;2;122;218;208', substr($keys[$id], 1))
                .$this->paint($style, ' '.$label);
        }

        return $this->paint(self::ACCENT, 'g').'  '.implode($this->width >= 80 ? '   ' : '  ', $labels);
    }

    public function rule(): string
    {
        return $this->paint(self::RULE, str_repeat('─', $this->width));
    }

    public function muted(string $text): string
    {
        return $this->paint(self::MUTED, $this->fit($text, $this->width));
    }

    public function row(string $label, bool $selected, string $detail = '', bool $reminder = false, bool $complete = false, ?string $project = null): string
    {
        $available = $this->width - 3;
        $detail = $this->fit($detail, (int) ($available * 0.4));
        $space = $available - ($detail === '' ? 0 : mb_strwidth($detail) + 2);
        $tag = $project !== null && $space >= 10 ? '  '.$this->fit('#'.$project, (int) ($space * 0.4)) : '';
        $label = $this->fit($label, $space - mb_strwidth($tag));
        $gap = str_repeat(' ', max(0, $available - mb_strwidth($label.$detail.$tag)));
        $prefix = $selected ? $this->paint(self::ACCENT, '▎') : ' ';
        $style = $selected ? self::SELECTED : '39';
        $meta = $reminder ? self::AMBER : self::MUTED;

        return $prefix.$this->paint($style.($complete ? ';'.self::GREEN : ''), ' '.$label)
            .$this->paint($style.';38;2;158;177;232', $tag.$gap)
            .($detail === '' ? '' : $this->paint($style.';'.$meta, $detail)).' ';
    }

    public function shortcuts(array $actions): string
    {
        $reserve = isset($actions['?']) ? 9 : 0;
        $items = [];
        $used = 0;
        foreach ($actions as $key => $label) {
            $size = mb_strwidth("$key $label") + ($items ? 3 : 0);
            if ($key === '?') {
                $reserve = 0;
            }
            if ($used + $size + $reserve > $this->width) {
                continue;
            }
            $items[] = $this->paint(self::ACCENT, $key).' '.$this->paint(self::MUTED, $label);
            $used += $size;
        }

        return implode('   ', $items);
    }

    public function prompt(string $label, string $hint): string
    {
        $hint = $hint === 'blank cancels' ? '' : ' ('.$hint.')';
        $label = $this->fit($label, $this->width - mb_strwidth($hint) - 5);

        return $this->paint(self::ACCENT, $label).$this->muted($hint).$this->paint(self::ACCENT, '  › ');
    }
}
