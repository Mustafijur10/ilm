<?php

namespace App\Domain\Accounts\Support;

final class PhoneNumber
{
    /** Returns the international format, or null when it is not a usable number. */
    public static function normalize(?string $input): ?string
    {
        $value = strtr($input ?? '', array_combine(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            range('0', '9'),
        ));
        $value = preg_replace('/[\s().-]+/u', '', $value) ?? '';

        $value = match (true) {
            str_starts_with($value, '00') => '+'.substr($value, 2),
            (bool) preg_match('/^01\d{9}$/', $value) => '+88'.$value,
            (bool) preg_match('/^8801\d{9}$/', $value) => '+'.$value,
            default => $value,
        };

        if (str_starts_with($value, '+880')) {
            return preg_match('/^\+8801[3-9]\d{8}$/', $value) ? $value : null;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $value) ? $value : null;
    }

    public static function isBangladeshi(string $phone): bool
    {
        return str_starts_with($phone, '+880');
    }

    /** +8801712345421 becomes +880 17•• ••• 421. */
    public static function mask(string $phone): string
    {
        return self::isBangladeshi($phone)
            ? '+880 '.substr($phone, 4, 2).'•• ••• '.substr($phone, -3)
            : substr($phone, 0, 3).' •••• '.substr($phone, -3);
    }
}
