<?php

namespace App\Domain\Settings;

use App\Models\AuditLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Business rules that admin can change. Agreements must copy the values they
 * started with, because a change here applies to new agreements only.
 */
final class Settings
{
    private const string CACHE = 'settings';

    private const array DEFAULTS = [
        'company' => [
            'name' => 'ILM',
            'hotline' => '[HOTLINE NUMBER]',
            'whatsapp' => '[WHATSAPP NUMBER]',
            'support_email' => '[SUPPORT EMAIL]',
            'safety_line' => '[SAFETY NUMBER]',
            'address' => '[OFFICE ADDRESS]',
            'trade_license' => '[NUMBER]',
        ],
        'fees' => [
            'trusted_discount_points' => 5,
            'due_days' => 7,
            'reminder_days' => [25, 35, 40],
            'pause_days' => 45,
            'replacement_days' => 30,
            'trusted_payments' => 5,
            'academy_share_percent' => 25,
        ],
        'payments' => [
            'bank_name' => '[BANK NAME]',
            'bank_account_name' => 'ILM',
            'bank_account_number' => '[ACCOUNT NUMBER]',
            'bank_routing' => '[ROUTING]',
            // Hundredths of a percent: 150 is 1.5%.
            'bkash_fee_basis_points' => 150,
            'nagad_fee_basis_points' => 140,
            'card_fee_basis_points' => 230,
            'matching_hours' => 48,
        ],
        'classes' => [
            'teacher_percent' => 90,
            'listing_fee_minor' => 0,
            'trial_lessons' => 1,
            'hold_minutes' => 30,
            'notice_days' => 5,
            'grace_days' => 3,
            'refund_days' => 7,
            'refund_lessons' => 2,
            'payout_day' => 1,
            'recording_days' => 90,
        ],
        'academy' => [
            // Paisa for one dollar, pound or dirham.
            'usd_rate' => 12000,
            'gbp_rate' => 15500,
            'aed_rate' => 3260,
            'trial_minutes' => 30,
            'notice_hours' => 6,
            'renew_days' => 5,
        ],
        'consult' => [
            'hold_minutes' => 15,
            'cancel_hours' => 6,
            'early_hours' => 2,
            'days_ahead' => 14,
            'short_percent' => 60,
            'follow_up_percent' => 40,
            'follow_up_days' => 90,
            'chat_days' => 30,
        ],
        'referrals' => [
            // Zero stops the reward.
            'tutor_reward_minor' => 50000,
            'guardian_credit_minor' => 20000,
        ],
        // [class], [mobile] and [password] are filled in.
        'logins' => [
            'student_sms_en' => 'ILM: Welcome to [class]. Login: [mobile], temporary password: [password] (valid 24 h). Set your own password at ilm.com.bd/login',
            'student_sms_bn' => 'ILM: [class] ক্লাসে স্বাগতম। লগইন: [mobile], অস্থায়ী পাসওয়ার্ড: [password] (২৪ ঘণ্টা)। নিজের পাসওয়ার্ড দিন: ilm.com.bd/login',
        ],
        'registration' => [
            'approve_guardian' => true,
            'approve_tutor' => true,
            'approve_family' => true,
            'auto_approve_guardian' => false,
            'require_email' => false,
            'nid_before_approval' => true,
        ],
        'areas' => [
            'min_tutors' => 40,
            'min_female_percent' => 30,
        ],
        // The moving banners on the home page.
        'carousel' => [
            'autoplay' => true,
            'arrows' => true,
            'dots' => true,
            'pause_on_hover' => true,
            'seconds' => 6,
        ],
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(string $group): array
    {
        $text = ['required', 'string', 'max:160'];
        $days = ['required', 'integer', 'between:1,365'];
        $percent = ['required', 'integer', 'between:0,100'];

        return match ($group) {
            'company' => array_fill_keys(array_keys(self::DEFAULTS['company']), $text),
            'fees' => [
                'trusted_discount_points' => $percent,
                'due_days' => $days,
                'reminder_days' => ['required', 'array', 'min:1', 'max:6'],
                'reminder_days.*' => ['integer', 'between:1,365', 'distinct'],
                'pause_days' => $days,
                'replacement_days' => $days,
                'trusted_payments' => ['required', 'integer', 'between:1,50'],
                'academy_share_percent' => $percent,
            ],
            'payments' => [
                ...array_fill_keys(['bank_name', 'bank_account_name', 'bank_account_number', 'bank_routing'], $text),
                ...array_fill_keys(
                    ['bkash_fee_basis_points', 'nagad_fee_basis_points', 'card_fee_basis_points'],
                    ['required', 'integer', 'between:0,1000'],
                ),
                'matching_hours' => ['required', 'integer', 'between:1,336'],
            ],
            'classes' => [
                'teacher_percent' => $percent,
                'listing_fee_minor' => ['required', 'integer', 'between:0,100000000'],
                'trial_lessons' => ['required', 'integer', 'between:0,5'],
                'hold_minutes' => ['required', 'integer', 'between:10,1440'],
                'notice_days' => ['required', 'integer', 'between:1,14'],
                'grace_days' => ['required', 'integer', 'between:0,14'],
                'refund_days' => $days,
                'refund_lessons' => ['required', 'integer', 'between:1,30'],
                'payout_day' => ['required', 'integer', 'between:1,28'],
                'recording_days' => $days,
            ],
            'academy' => [
                ...array_fill_keys(['usd_rate', 'gbp_rate', 'aed_rate'], ['required', 'integer', 'between:100,1000000']),
                'trial_minutes' => ['required', 'integer', 'between:15,90'],
                'notice_hours' => ['required', 'integer', 'between:1,72'],
                'renew_days' => ['required', 'integer', 'between:1,14'],
            ],
            'consult' => [
                'hold_minutes' => ['required', 'integer', 'between:10,120'],
                'cancel_hours' => ['required', 'integer', 'between:1,72'],
                'early_hours' => ['required', 'integer', 'between:1,72'],
                'days_ahead' => ['required', 'integer', 'between:3,60'],
                'short_percent' => ['required', 'integer', 'between:10,100'],
                'follow_up_percent' => ['required', 'integer', 'between:10,100'],
                'follow_up_days' => $days,
                'chat_days' => $days,
            ],
            'referrals' => array_fill_keys(array_keys(self::DEFAULTS['referrals']), ['required', 'integer', 'between:0,1000000']),
            'logins' => array_fill_keys(
                ['student_sms_en', 'student_sms_bn'],
                ['required', 'string', 'max:300', 'regex:/\[mobile\]/', 'regex:/\[password\]/'],
            ),
            'registration' => array_fill_keys(array_keys(self::DEFAULTS['registration']), ['required', 'boolean']),
            'areas' => ['min_tutors' => ['required', 'integer', 'between:0,10000'], 'min_female_percent' => $percent],
            'carousel' => [
                ...array_fill_keys(['autoplay', 'arrows', 'dots', 'pause_on_hover'], ['required', 'boolean']),
                'seconds' => ['required', 'integer', 'between:3,30'],
            ],
        };
    }

    public function get(string $key): mixed
    {
        return Arr::get($this->all(), $key);
    }

    /** @return array<string, mixed> */
    public function group(string $group): array
    {
        return $this->all()[$group];
    }

    /** @param array<string, mixed> $values Already checked with rules(). */
    public function update(string $group, array $values): void
    {
        $old = $this->group($group);
        $new = [...$old, ...$values];
        $changed = array_filter($new, fn (mixed $value, string $key): bool => $value !== $old[$key], ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            return;
        }

        DB::transaction(function () use ($group, $new, $old, $changed): void {
            DB::table('settings')->updateOrInsert(
                ['group' => $group],
                ['values' => json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'updated_at' => now()],
            );
            AuditLog::record("settings.{$group}", null, [
                'from' => array_intersect_key($old, $changed),
                'to' => $changed,
            ]);
        });

        Cache::forget(self::CACHE);
    }

    /** @return array<string, array<string, mixed>> */
    private function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE, fn (): array => DB::table('settings')
            ->pluck('values', 'group')
            ->map(fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
            ->all());

        $all = [];

        foreach (self::DEFAULTS as $group => $defaults) {
            $all[$group] = [...$defaults, ...array_intersect_key($saved[$group] ?? [], $defaults)];
        }

        return $all;
    }
}
