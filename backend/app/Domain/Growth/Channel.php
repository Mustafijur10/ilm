<?php

namespace App\Domain\Growth;

/** How people found ILM. */
enum Channel: string
{
    case Search = 'search';
    case Facebook = 'facebook';
    case Referral = 'referral';
    case Partner = 'partner';
    case Ads = 'ads';
    case Sms = 'sms';
    case Phone = 'phone';
}
