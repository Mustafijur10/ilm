<?php

namespace App\Domain\Classes\Enums;

enum EnrolmentStatus: string
{
    case Trial = 'trial';
    /** Waits for the first payment. */
    case Pending = 'pending';
    case Active = 'active';
    case Ended = 'ended';
}
