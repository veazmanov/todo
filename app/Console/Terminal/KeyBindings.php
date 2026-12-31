<?php

namespace App\Console\Terminal;

use App\Enums\PlanningDestination;

final class KeyBindings
{
    public const VIEWS = ['t' => PlanningDestination::Today, 'i' => PlanningDestination::Inbox, 'p' => 'projects', 'w' => PlanningDestination::ThisWeek, 'S' => PlanningDestination::Someday, 'd' => 'ideas'];

    public const REORDER = ['J' => 1, 'K' => -1];

    public const SCHEDULE = 's';

    public const MOVES = ['st' => PlanningDestination::Today, 'sw' => PlanningDestination::ThisWeek, 'sm' => PlanningDestination::Maybe, 'ss' => PlanningDestination::Someday, 'si' => PlanningDestination::Inbox];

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

    public const BACK = 'Ctrl+O';

    public const FORWARD = 'Ctrl+I';

    public const STEPS = ['[' => -10, ']' => 10, 'j' => 1, 'k' => -1];

    public const NEXT = 'j';

    public const PREVIOUS = 'k';

    public const OPEN = 'Enter';

    public const ADD = 'a';

    public const INSERT = 'o';

    public const RENAME = 'e';

    public const NOTES = 'n';

    public const COPY = 'c';

    public const COMPLETE = 'x';

    public const DISMISS = 'D';

    public const UNDO = 'u';

    public const AGENT = 'A';

    public const REMINDERS = 'r';

    public const REFRESH = 'R';

    public const QUIT = 'q';

    public static function normalize(string|false $key): string
    {
        return match ($key) {
            false, "\x03", "\x04" => self::QUIT,
            "\r", "\n" => self::OPEN,
            "\033[B" => self::NEXT,
            "\033[A" => self::PREVIOUS,
            "\x0f" => self::BACK,
            "\t" => self::FORWARD,
            default => $key,
        };
    }

    public static function commands(bool $ideas, bool $projects, bool $selected, bool $archive = false, bool $linked = false, bool $planning = false): array
    {
        $commands = [($ideas ? self::IDEA_GO : self::GO) => 'Go to project'];
        $commands += [self::BACK => 'Back one page', self::FORWARD => 'Forward one page'];
        $commands += [self::AGENT => 'AI entry', self::REMINDERS => 'Open reminders'];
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
        } elseif ($projects) {
            $commands[self::ARCHIVES] = $archive ? 'View active projects' : 'View archived projects';
            if (! $archive) {
                $commands[self::ADD] = 'New project';
                $commands[self::UNDO] = 'Undo last task change';
            }
            if ($selected) {
                $commands[self::ARCHIVE] = $archive ? 'Restore project' : 'Archive project';
                $commands[self::OPEN] = $archive ? 'Inspect project' : 'Open selected project';
            }
        } else {
            $commands[self::UNDO] = 'Undo last edit, dismissal or completion';
            if ($planning) {
                $commands['O'] = 'Insert above';
            }
            $commands[self::INSERT] = 'Add task';
            if ($selected) {
                $commands[self::OPEN] = 'Inspect task';
                $commands[self::COPY] = 'Copy title and notes';
                if ($planning) {
                    $commands += ['J' => 'Move down', 'K' => 'Move up', 'E' => 'Append to title'];
                }
                foreach (self::scheduleLabels($linked) as $key => $label) {
                    $commands[$key] = 'Schedule · '.$label;
                }
                $commands += [self::COMPLETE => 'Complete task', self::DISMISS => 'Dismiss task'];
            }
        }
        if ($selected && ! $projects) {
            $commands += [self::LINK => 'Choose list / project', self::NOTES => 'Edit notes', self::RENAME => $planning ? 'Edit title inline' : 'Rename'];
        }

        return $commands + [self::REFRESH => 'Refresh', self::QUIT => 'Quit'];
    }

    public static function scheduleLabels(bool $linked): array
    {
        $labels = [];
        foreach (self::MOVES as $keys => $destination) {
            $labels[$keys] = match ($destination) {
                PlanningDestination::Maybe => 'Maybe · if time permits today',
                PlanningDestination::Someday => 'Someday',
                default => $destination->label($linked),
            };
        }

        return $labels;
    }
}
