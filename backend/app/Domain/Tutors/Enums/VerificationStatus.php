<?php

namespace App\Domain\Tutors\Enums;

enum VerificationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Reupload = 'reupload';
    case Rejected = 'rejected';

    /** The tutor may add or replace files. */
    public function isOpen(): bool
    {
        return $this === self::Draft || $this === self::Reupload;
    }
}
