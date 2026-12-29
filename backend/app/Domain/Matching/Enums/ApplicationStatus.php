<?php

namespace App\Domain\Matching\Enums;

enum ApplicationStatus: string
{
    case Applied = 'applied';
    case Shortlisted = 'shortlisted';
    case Chosen = 'chosen';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    /** Both sides may see each other's phone number and agree a demo. */
    public function sharesContact(): bool
    {
        return in_array($this, [self::Shortlisted, self::Chosen], true);
    }
}
