<?php

namespace App\Domain\Payments\Enums;

enum PaymentStatus: string
{
    /** The payer is at the gateway. */
    case Started = 'started';
    /** Staff compare it with the bank statement. */
    case Checking = 'checking';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
}
