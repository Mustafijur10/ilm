<?php

namespace App\Domain\Classes\Enums;

enum ClassroomStatus: string
{
    case Draft = 'draft';
    case Review = 'review';
    case Live = 'live';
    case Paused = 'paused';
    case Closed = 'closed';

    /** The teacher may still change the seats, the fee and who it is for. */
    public function isOpenForChanges(): bool
    {
        return in_array($this, [self::Draft, self::Review], true);
    }
}
