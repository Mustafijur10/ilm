<?php

namespace App\Domain\Matching\Enums;

enum DemoStatus: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case Declined = 'declined';
    /** Another time was proposed instead. */
    case Replaced = 'replaced';
}
