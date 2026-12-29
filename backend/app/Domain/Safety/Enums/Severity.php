<?php

namespace App\Domain\Safety\Enums;

enum Severity: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
}
