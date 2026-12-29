<?php

namespace App\Enums;

enum PlanningDestination: string
{
    case Today = 'today';
    case ThisWeek = 'this-week';
    case Inbox = 'inbox';
    case Maybe = 'maybe';

    public function label(bool $inProject = false): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::ThisWeek => 'This Week',
            self::Inbox => $inProject ? 'Not planned' : 'Inbox',
            self::Maybe => 'Maybe',
        };
    }

    /** Maybe is a section of Today, never a separate stored list. */
    public function list(): self
    {
        return $this === self::Maybe ? self::Today : $this;
    }

    /** @return list<self> */
    public static function lists(): array
    {
        return [self::Today, self::ThisWeek, self::Inbox];
    }
}
