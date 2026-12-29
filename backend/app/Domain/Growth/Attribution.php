<?php

namespace App\Domain\Growth;

use App\Models\Campaign;
use App\Models\User;

/** Remembers on a new account what brought this person to the website. */
final readonly class Attribution
{
    /** The website writes this cookie on the first visit: channel, campaign code and referral code. */
    public const string COOKIE = 'ILM_SOURCE';

    public function __construct(private Referrals $referrals) {}

    public function stamp(User $user): void
    {
        // Staff who create an account have a cookie of their own.
        if (auth()->guard('web')->check()) {
            return;
        }

        $cookie = request()->cookie(self::COOKIE);
        parse_str(is_string($cookie) ? substr($cookie, 0, 300) : '', $source);
        $text = fn (string $key): string => is_string($source[$key] ?? null) ? $source[$key] : '';
        $campaign = $text('k') === '' ? null : Campaign::firstWhere('code', $text('k'));
        $referred = $text('r') !== '' && $this->referrals->join($user, $text('r'));

        $user->update([
            'campaign_id' => $campaign?->id,
            'channel' => $referred ? Channel::Referral : ($campaign->channel ?? Channel::tryFrom($text('c'))),
        ]);
    }
}
