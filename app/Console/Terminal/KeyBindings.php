<?php

namespace App\Console\Terminal;

use App\Models\TodoList;

final class KeyBindings
{
    public const VIEWS = ['t' => 'today', 'i' => 'inbox', 'p' => 'projects', 'w' => 'this-week'];

    public const MOVES = ['m' => 'maybe', 'W' => 'this-week', 'T' => 'today', 'I' => 'inbox'];

    public const NEXT = 'j';

    public const PREVIOUS = 'k';

    public const OPEN = 'Enter';

    public const ADD = 'a';

    public const RENAME = 'e';

    public const NOTES = 'n';

    public const COMPLETE = 'x';

    public const REFRESH = 'r';

    public const QUIT = 'q';

    public static function normalize(string|false $key): string
    {
        return match ($key) {
            false, "\x03", "\x04" => self::QUIT,
            "\r", "\n" => self::OPEN,
            default => $key,
        };
    }

    public static function navigation(): string
    {
        $labels = self::labels(self::VIEWS);
        $labels[] = self::REFRESH.' Refresh';
        $labels[] = self::QUIT.' Quit';

        return ' '.implode('  ', $labels);
    }

    public static function actions(bool $projects): string
    {
        $select = ' '.self::NEXT.'/'.self::PREVIOUS.' Select   ';

        return $select.($projects ? self::OPEN.' Open project' : implode('   ', [
            self::ADD.' Add', self::RENAME.' Rename', self::NOTES.' Notes (Vim)', self::COMPLETE.' Complete',
        ]));
    }

    public static function moves(bool $inProject): string
    {
        return ' Move   '.implode('  ', self::labels(self::MOVES, $inProject));
    }

    private static function labels(array $bindings, bool $inProject = false): array
    {
        $labels = [];
        foreach ($bindings as $key => $target) {
            $name = match ($target) {
                'projects' => 'Projects',
                'maybe' => 'Maybe',
                'inbox' => $inProject ? 'Not planned' : 'Inbox',
                default => TodoList::PLANNING[$target],
            };
            $labels[] = "$key $name";
        }

        return $labels;
    }
}
