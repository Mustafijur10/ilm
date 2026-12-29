<?php

namespace App\Domain\Matching\Enums;

enum RequirementStatus: string
{
    /** The area is not open yet. */
    case Waitlisted = 'waitlisted';
    case Open = 'open';
    case Shortlisted = 'shortlisted';
    case Demo = 'demo';
    case Started = 'started';
    case Closed = 'closed';

    /** @return list<self> Still looking for a tutor. */
    public static function active(): array
    {
        return [self::Waitlisted, self::Open, self::Shortlisted, self::Demo];
    }

    /** @return list<self> Tutors may still apply. */
    public static function accepting(): array
    {
        return [self::Open, self::Shortlisted, self::Demo];
    }
}
