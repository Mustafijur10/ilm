<?php

namespace App\Domain\Safety\Enums;

enum Outcome: string
{
    case Settled = 'settled';
    case Warned = 'warned';
    case Suspended = 'suspended';
    case NoAction = 'no_action';
}
