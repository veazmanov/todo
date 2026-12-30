<?php

namespace App\Console\Terminal;

use App\Enums\PlanningDestination;

final class KeyBindings
{
    public const VIEWS = ['t' => PlanningDestination::Today, 'i' => PlanningDestination::Inbox, 'p' => 'projects', 'w' => PlanningDestination::ThisWeek, 's' => PlanningDestination::Someday, 'd' => 'ideas'];

    public const MOVES = ['m' => PlanningDestination::Maybe, 'W' => PlanningDestination::ThisWeek, 'T' => PlanningDestination::Today, 'I' => PlanningDestination::Inbox, 'S' => PlanningDestination::Someday];

    public const SEARCH = '/';

    public const PALETTE = ':';

    public const GLOBAL_SEARCH = 'global-search';

    public const GO = 'g';

    public const IDEA_GO = 'G';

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

    public static function commands(bool $ideas, bool $projects, bool $selected, bool $archive = false): array
    {
        $commands = [($ideas ? self::IDEA_GO : self::GO) => 'Go to project'];
        foreach (self::VIEWS as $key => $target) {
            $commands[$key] = 'Open '.(is_string($target) ? ucfirst($target) : $target->label());
        }
        $commands[self::GLOBAL_SEARCH] = 'Search tasks, projects and ideas';
        if ($ideas) {
            $commands[self::ARCHIVES] = $archive ? 'View active ideas' : 'View archived ideas';
            $commands[self::SEARCH] = 'Filter ideas';
            if (! $archive) {
                $commands[self::ADD] = 'Add idea';
            }
            if ($selected) {
                $commands += [self::TAGS => 'Edit tags', self::ARCHIVE => $archive ? 'Restore idea' : 'Archive idea'];
                if (! $archive) {
                    $commands += [self::TO_TASK => 'Promote to task', self::TO_PROJECT => 'Promote to project'];
                }
            }
        } else {
            $commands[self::UNDO] = 'Undo last dismissal or completion';
            $commands[self::ADD] = $projects ? 'New project' : 'Add task';
            if ($selected) {
                $commands[self::OPEN] = $projects ? 'Open selected project' : 'Inspect task';
                if (! $projects) {
                    foreach (self::MOVES as $key => $destination) {
                        $commands[$key] = 'Move to '.$destination->label();
                    }
                    $commands += [self::COMPLETE => 'Complete task', self::DISMISS => 'Dismiss task'];
                }
            }
        }
        if ($selected && ! $projects) {
            $commands += [self::LINK => 'Assign project', self::NOTES => 'Edit notes', self::RENAME => 'Rename'];
        }

        return $commands + [self::REFRESH => 'Refresh', self::QUIT => 'Quit'];
    }

    public static function navigation(bool $ideas = false): string
    {
        $labels = self::labels(self::VIEWS);
        $labels[] = ($ideas ? self::IDEA_GO : self::GO).' Go to';
        $labels[] = self::QUIT.' Quit';
        $labels[] = self::REFRESH.' Refresh';

        return implode(' ', $labels);
    }

    public static function actions(bool $projects): string
    {
        $select = ' '.self::NEXT.'/'.self::PREVIOUS.' Select   ';

        return $select.($projects ? self::ADD.' New project   '.self::OPEN.' Open project   '.self::UNDO.' Undo' : implode('  ', [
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
