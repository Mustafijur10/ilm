<?php

namespace App\Domain\Accounts\Enums;

enum ReviewReason: string
{
    case FalseInformation = 'false_information';
    case Duplicate = 'duplicate';
    case OutsideArea = 'outside_area';
    case Unreachable = 'unreachable';
}
