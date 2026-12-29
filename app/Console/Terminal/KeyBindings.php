<?php

namespace App\Console\Terminal;

use App\Enums\PlanningDestination;

final class KeyBindings
{
    public const VIEWS = ['t' => PlanningDestination::Today, 'i' => PlanningDestination::Inbox, 'p' => 'projects', 'w' => PlanningDestination::ThisWeek, 's' => PlanningDestination::Someday, 'd' => 'ideas'];

    public const MOVES = ['m' => PlanningDestination::Maybe, 'W' => PlanningDestination::ThisWeek, 'T' => PlanningDestination::Today, 'I' => PlanningDestination::Inbox, 'S' => PlanningDestination::Someday];

    public const SEARCH = '/';

    public const TAGS = 'g';

    public const LINK = 'l';

    public const ARCHIVE = 'z';

    public const ARCHIVES = 'Z';

    public const TO_TASK = 'T';

    public const TO_PROJECT = 'P';

    public const NEXT = 'j';

    public const PREVIOUS = 'k';

    public const OPEN = 'Enter';

    public const ADD = 'a';

    public const RENAME = 'e';

    public const NOTES = 'n';

    public const COMPLETE = 'x';

    public const DISMISS = 'D';

    public const UNDO = 'u';

    public const REFRESH = 'r';

    public const QUIT = 'q';

    public static function ideaActions(bool $archive): array
    {
        $browse = self::NEXT.'/'.self::PREVIOUS.' Select  '.self::SEARCH.' Search  '.self::ARCHIVES.($archive ? ' Show active' : ' Show archived');
        $edit = self::RENAME.' Rename  '.self::NOTES.' Notes  '.self::TAGS.' Tags  '.self::LINK.' Link';
        $promote = self::TO_TASK.' To task  '.self::TO_PROJECT.' To project';

        return [
            $browse.($archive ? '' : '  '.self::ADD.' Add').'  '.self::ARCHIVE.($archive ? ' Restore' : ' Archive'),
            $edit.($archive ? '' : '  '.$promote),
        ];
    }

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

        return implode(' ', $labels);
    }

    public static function actions(bool $projects): string
    {
        $select = ' '.self::NEXT.'/'.self::PREVIOUS.' Select   ';

        return $select.($projects ? self::OPEN.' Open project   '.self::UNDO.' Undo' : implode('  ', [
            self::ADD.' Add', self::RENAME.' Rename', self::NOTES.' Notes', self::LINK.' Link', self::COMPLETE.' Complete', self::DISMISS.' Dismiss', self::UNDO.' Undo',
        ]));
    }

    public static function moves(bool $inProject): string
    {
        return ' Move  '.implode(' ', self::labels(self::MOVES, $inProject));
    }

    private static function labels(array $bindings, bool $inProject = false): array
    {
        $labels = [];
        foreach ($bindings as $key => $target) {
            $name = is_string($target) ? ucfirst($target) : $target->label($inProject);
            $labels[] = "$key $name";
        }

        return $labels;
    }
}
