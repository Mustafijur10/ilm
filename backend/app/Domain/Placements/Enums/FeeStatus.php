<?php

namespace App\Domain\Placements\Enums;

/** Overdue and paused follow from the dates, so they are not stored here. */
enum FeeStatus: string
{
    /** No fee before the first salary. */
    case Waiting = 'waiting';
    case Due = 'due';
    case Paid = 'paid';
    case Waived = 'waived';

    /** @return list<self> */
    public static function unsettled(): array
    {
        return [self::Waiting, self::Due];
    }
}
