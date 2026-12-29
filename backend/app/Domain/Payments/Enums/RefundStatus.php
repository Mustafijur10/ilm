<?php

namespace App\Domain\Payments\Enums;

enum RefundStatus: string
{
    case Open = 'open';
    /** Decided, and on its way. Staff send it by hand when the gateway cannot. */
    case Approved = 'approved';
    case Sent = 'sent';
    case Declined = 'declined';
}
