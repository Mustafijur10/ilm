<?php

namespace App\Domain\Accounts\Enums;

enum ReviewDecision: string
{
    case Approved = 'approved';
    case InfoRequested = 'info_requested';
    case Rejected = 'rejected';

    public function status(): AccountStatus
    {
        return match ($this) {
            self::Approved => AccountStatus::Active,
            self::InfoRequested => AccountStatus::InfoRequested,
            self::Rejected => AccountStatus::Rejected,
        };
    }
}
