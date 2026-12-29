<?php

namespace App\Domain\Academy;

/** Where Bangladeshi families live, with the clocks used there. The first zone is the usual one. */
final class Countries
{
    public const array ZONES = [
        'AE' => ['Asia/Dubai'],
        'SA' => ['Asia/Riyadh'],
        'QA' => ['Asia/Qatar'],
        'KW' => ['Asia/Kuwait'],
        'OM' => ['Asia/Muscat'],
        'BH' => ['Asia/Bahrain'],
        'GB' => ['Europe/London'],
        'IE' => ['Europe/Dublin'],
        'IT' => ['Europe/Rome'],
        'FR' => ['Europe/Paris'],
        'DE' => ['Europe/Berlin'],
        'ES' => ['Europe/Madrid'],
        'PT' => ['Europe/Lisbon'],
        'SE' => ['Europe/Stockholm'],
        'US' => ['America/New_York', 'America/Chicago', 'America/Denver', 'America/Phoenix', 'America/Los_Angeles'],
        'CA' => ['America/Toronto', 'America/Winnipeg', 'America/Edmonton', 'America/Vancouver', 'America/Halifax'],
        'AU' => ['Australia/Sydney', 'Australia/Melbourne', 'Australia/Brisbane', 'Australia/Adelaide', 'Australia/Perth'],
        'NZ' => ['Pacific/Auckland'],
        'MY' => ['Asia/Kuala_Lumpur'],
        'SG' => ['Asia/Singapore'],
        'JP' => ['Asia/Tokyo'],
        'KR' => ['Asia/Seoul'],
    ];

    /** @return array<string, mixed> Rules for the country and its zone. */
    public static function rules(?string $country): array
    {
        return [
            'country' => ['required', 'string', 'in:'.implode(',', array_keys(self::ZONES))],
            'timezone' => ['required', 'string', 'in:'.implode(',', self::ZONES[$country] ?? [])],
        ];
    }
}
