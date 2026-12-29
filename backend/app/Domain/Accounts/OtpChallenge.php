<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Exceptions\ApiException;
use App\Integrations\Sms\SendCode;
use App\Models\OtpCode;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One SMS code in progress, tied to the visitor's browser session. A code is
 * useless in any other browser, and everything learned before the code is
 * confirmed (such as the register form) stays in the session.
 */
final readonly class OtpChallenge
{
    private const string KEY = 'otp_challenge';

    public function __construct(private Session $session) {}

    /**
     * When $phone is null no account matched. Everything then behaves the same
     * except that no SMS leaves, so nobody can test which numbers have accounts.
     *
     * @param  array<string, mixed>  $data
     */
    public function start(OtpPurpose $purpose, string $typed, ?string $phone, array $data = []): void
    {
        $typedPhone = PhoneNumber::normalize($typed);

        $this->issue([
            'purpose' => $purpose->value,
            'phone' => $phone,
            'limit_key' => hash('sha256', $purpose->value.'|'.($phone ?? $typedPhone ?? mb_strtolower(trim($typed)))),
            // Only repeat what the visitor typed; never reveal the number behind an email.
            'sent_to' => $typedPhone === null ? null : PhoneNumber::mask($typedPhone),
            'data' => $data,
        ]);
    }

    public function resend(): void
    {
        $this->issue($this->session->get(self::KEY) ?? throw new ApiException('code_expired'));
    }

    /**
     * Checks the code and ends the challenge.
     *
     * @return array{purpose: OtpPurpose, phone: ?string, data: array<string, mixed>}
     */
    public function verify(string $code): array
    {
        $challenge = $this->session->get(self::KEY) ?? throw new ApiException('code_expired');

        // Counting first, in one statement, keeps parallel guesses within the limit.
        $counted = OtpCode::query()
            ->whereKey($challenge['otp_id'])
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', config('ilm.otp.attempts'))
            ->increment('attempts');

        if ($counted === 0) {
            throw new ApiException('code_expired');
        }

        $otp = OtpCode::findOrFail($challenge['otp_id']);

        if (! hash_equals($otp->code_hash, $this->hash($code))) {
            throw new ApiException('code_wrong', extra: [
                'attempts_left' => max(0, config('ilm.otp.attempts') - $otp->attempts),
            ]);
        }

        if (OtpCode::whereKey($otp->id)->whereNull('consumed_at')->update(['consumed_at' => now()]) === 0) {
            throw new ApiException('code_expired');
        }

        $this->session->forget(self::KEY);

        return [
            'purpose' => $otp->purpose,
            'phone' => $challenge['phone'],
            'data' => $challenge['data'],
        ];
    }

    /** @return array<string, mixed>|null What the verify page needs to show. */
    public function current(): ?array
    {
        $challenge = $this->session->get(self::KEY);

        return $challenge === null ? null : [
            'id' => $challenge['otp_id'],
            'purpose' => $challenge['purpose'],
            'sent_to' => $challenge['sent_to'],
            'expires_in' => max(0, $challenge['expires_at'] - now()->timestamp),
            'resend_in' => RateLimiter::availableIn("otp-wait:{$challenge['limit_key']}"),
        ];
    }

    /** @param array<string, mixed> $challenge */
    private function issue(array $challenge): void
    {
        $this->enforceLimits($challenge['limit_key']);

        if (isset($challenge['otp_id'])) {
            OtpCode::whereKey($challenge['otp_id'])->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(config('ilm.otp.minutes'));

        $otp = OtpCode::create([
            'purpose' => $challenge['purpose'],
            'code_hash' => $this->hash($code),
            'expires_at' => $expires,
        ]);

        $this->session->put(self::KEY, [
            ...$challenge,
            'otp_id' => $otp->id,
            'expires_at' => $expires->timestamp,
        ]);

        if ($challenge['phone'] !== null) {
            SendCode::dispatchAfterResponse($challenge['phone'], __('sms.code', [
                'code' => $code,
                'minutes' => config('ilm.otp.minutes'),
            ]));
        }
    }

    private function enforceLimits(string $key): void
    {
        $wait = "otp-wait:{$key}";
        $hour = "otp-hour:{$key}";
        $ip = 'otp-ip:'.request()->ip();

        if (RateLimiter::tooManyAttempts($wait, 1)) {
            throw new ApiException('code_just_sent', 429, ['retry_after' => RateLimiter::availableIn($wait)]);
        }

        foreach ([$hour => config('ilm.otp.per_hour'), $ip => 60] as $limit => $max) {
            if (RateLimiter::tooManyAttempts($limit, $max)) {
                throw new ApiException('too_many_codes', 429, ['retry_after' => RateLimiter::availableIn($limit)]);
            }
        }

        RateLimiter::hit($wait, config('ilm.otp.resend_seconds'));
        RateLimiter::hit($hour, 3600);
        RateLimiter::hit($ip, 3600);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
