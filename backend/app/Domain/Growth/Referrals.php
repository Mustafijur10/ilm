<?php

namespace App\Domain\Growth;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Settings\Settings;
use App\Models\AuditLog;
use App\Models\Credit;
use App\Models\Placement;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * People who bring others get a reward once, when the tuition of the new person
 * is certain: the tutor's fee is paid. A made-up account never earns more than it costs.
 */
final readonly class Referrals
{
    /** Without letters and digits that look alike. */
    private const string LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private Settings $settings, private Ledger $ledger, private Notifier $notifier) {}

    public function codeOf(User $user): string
    {
        while ($user->referral_code === null) {
            $code = implode('', array_map(fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 7)));

            if (! User::where('referral_code', $code)->exists()) {
                User::whereKey($user->id)->whereNull('referral_code')->update(['referral_code' => $code]);
                $user->refresh();
            }
        }

        return $user->referral_code;
    }

    /** False when the code belongs to nobody who can refer. */
    public function join(User $new, string $code): bool
    {
        $referrer = User::where('referral_code', Str::upper($code))->where('status', AccountStatus::Active)->first();

        if ($referrer === null || $referrer->is($new) || in_array($referrer->role(), Role::STAFF, true)) {
            return false;
        }

        Referral::firstOrCreate(['user_id' => $new->id], ['referrer_id' => $referrer->id]);

        return true;
    }

    /** The fee of this tuition is paid. Runs inside the payment's transaction. */
    public function confirmed(Placement $placement): void
    {
        $both = [$placement->guardian_id, $placement->tutorProfile->user_id];

        foreach (Referral::whereIn('user_id', $both)->whereNull('rewarded_at')->lockForUpdate()->get() as $referral) {
            // Nobody is paid for a tuition with themselves.
            if (! in_array($referral->referrer_id, $both, true)) {
                $this->reward($referral);
            }
        }
    }

    private function reward(Referral $referral): void
    {
        $referrer = $referral->referrer;
        $asCredit = ! in_array($referrer->role(), [Role::Tutor, Role::Consultant], true);
        $amount = $this->settings->get($asCredit ? 'referrals.guardian_credit_minor' : 'referrals.tutor_reward_minor');

        if ($referrer->status !== AccountStatus::Active || $amount === 0) {
            return;
        }

        $referral->update(['reward_minor' => $amount, 'as_credit' => $asCredit, 'rewarded_at' => now()]);

        if ($asCredit) {
            Credit::create(['user_id' => $referrer->id, 'amount_minor' => $amount, 'reason' => 'referral']);
        } else {
            $this->ledger->post('referral', "referral:{$referral->id}", 'BDT', [
                [Account::ReferralCosts, $amount, null],
                [Account::TeacherShare, -$amount, $referrer->id],
            ]);
        }

        AuditLog::record('referral.rewarded', $referral, ['amount' => $amount, 'as_credit' => $asCredit]);
        $this->notifier->send($referrer, $asCredit ? NoticeEvent::ReferralCredit : NoticeEvent::ReferralReward, ['amount' => intdiv($amount, 100)]);
    }
}
