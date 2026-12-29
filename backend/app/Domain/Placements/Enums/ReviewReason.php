<?php

namespace App\Domain\Placements\Enums;

/** Why a tutor asks to lower or drop a fee. */
enum ReviewReason: string
{
    case NotPaid = 'not_paid';
    case EndedEarly = 'ended_early';
    case LowerSalary = 'lower_salary';
}
