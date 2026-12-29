<?php

namespace App\Domain\Payments\Enums;

enum PaymentMethod: string
{
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case Card = 'card';
    case Bank = 'bank';
    case Cash = 'cash';

    /** Paid at a gateway, which confirms the payment itself. */
    public function isOnline(): bool
    {
        return in_array($this, [self::Bkash, self::Nagad, self::Card], true);
    }

    /** @return list<self> What payers can choose for this currency. */
    public static function for(string $currency): array
    {
        return $currency === 'BDT' ? [self::Bkash, self::Nagad, self::Card, self::Bank] : [self::Card];
    }
}
