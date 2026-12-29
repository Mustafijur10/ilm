<?php

namespace App\Domain\Placements\Enums;

enum EndReason: string
{
    case Finished = 'finished';
    case NotSatisfied = 'not_satisfied';
    case NotPaid = 'not_paid';
    case ScheduleChanged = 'schedule_changed';
    case Other = 'other';
}
