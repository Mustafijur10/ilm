<?php

namespace App\Domain\Accounts\Enums;

enum AccountStatus: string
{
    case PendingReview = 'pending_review';
    case InfoRequested = 'info_requested';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    // Deleted by its owner. Name and number are gone.
    case Closed = 'closed';

    /** @return list<self> */
    public static function waiting(): array
    {
        return [self::PendingReview, self::InfoRequested];
    }
}
