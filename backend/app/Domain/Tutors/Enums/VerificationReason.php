<?php

namespace App\Domain\Tutors\Enums;

enum VerificationReason: string
{
    case Unclear = 'unclear';
    case WrongDocument = 'wrong_document';
    case NameMismatch = 'name_mismatch';
    case Expired = 'expired';
    case NotGenuine = 'not_genuine';
    case NotEnough = 'not_enough';
}
