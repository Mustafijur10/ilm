<?php

namespace App\Domain\Notifications;

enum MessageChannel: string
{
    case Sms = 'sms';
    case Email = 'email';
}
