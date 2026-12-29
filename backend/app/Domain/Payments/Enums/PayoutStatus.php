<?php

namespace App\Domain\Payments\Enums;

enum PayoutStatus: string
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case Approved = 'approved';
    case Sent = 'sent';
}
