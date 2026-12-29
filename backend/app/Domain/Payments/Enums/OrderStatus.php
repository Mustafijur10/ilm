<?php

namespace App\Domain\Payments\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    /** The whole amount went back. */
    case Refunded = 'refunded';
    case Expired = 'expired';
}
