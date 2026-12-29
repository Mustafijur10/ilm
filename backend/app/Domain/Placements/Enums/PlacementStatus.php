<?php

namespace App\Domain\Placements\Enums;

enum PlacementStatus: string
{
    /** The guardian chose the tutor, who has not agreed yet. */
    case Proposed = 'proposed';
    case Active = 'active';
    case Ended = 'ended';
    case Declined = 'declined';
}
