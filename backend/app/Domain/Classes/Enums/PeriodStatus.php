<?php

namespace App\Domain\Classes\Enums;

enum PeriodStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Refunded = 'refunded';
}
