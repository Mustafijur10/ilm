<?php

namespace App\Domain\Payments;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PayoutStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\LedgerEntry;
use App\Models\LedgerJournal;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\PayoutBatch;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Pays teachers and consultants once a month what ILM holds for them. */
final readonly class Payouts
{
    public function __construct(private Ledger $ledger, private Settings $settings, private Notifier $notifier) {}

    /** Runs every day and does something on the payout day, or on a later day when that one was missed. */
    public function runDay(?CarbonImmutable $today = null): void
    {
        $today ??= CarbonImmutable::today('Asia/Dhaka')->shiftTimezone('UTC');
        $day = $today->setDay($this->settings->get('classes.payout_day'));

        if ($today->gte($day) && ! PayoutBatch::where('day', $day->toDateString())->exists()) {
            $this->prepare($day);
        }
    }

    public function prepare(CarbonImmutable $day): PayoutBatch
    {
        return DB::transaction(function () use ($day): PayoutBatch {
            $batch = PayoutBatch::create(['day' => $day->toDateString()]);
            $people = LedgerEntry::where('account', Account::TeacherShare)->where('currency', 'BDT')->whereNotNull('user_id')
                ->groupBy('user_id')->havingRaw('sum(amount_minor) < 0')->pluck('user_id');

            foreach ($people as $user) {
                $amount = $this->payable($user);

                if ($amount > 0) {
                    $batch->payouts()->create(['user_id' => $user, 'amount_minor' => $amount, 'status' => PayoutStatus::Scheduled]);
                }
            }

            return $batch;
        });
    }

    /** What ILM owes a person, without money that is on its way or that a payer asks back. */
    public function payable(int $user, ?Payout $except = null): int
    {
        $owed = -$this->ledger->balance(Account::TeacherShare, userId: $user);
        $waiting = (int) Payout::where('user_id', $user)->where('status', '!=', PayoutStatus::Sent)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))->sum('amount_minor');
        $asked = Refund::with('order')->where('status', RefundStatus::Open)
            ->whereIn('order_id', LedgerJournal::select('order_id')->whereNotNull('order_id')
                ->whereHas('entries', fn ($entry) => $entry->where('account', Account::TeacherShare)->where('user_id', $user)))->get()
            ->sum(fn (Refund $refund): int => collect($refund->order->kind->sale()->split($refund->order, $refund->amount_minor))
                ->filter(fn ($share): bool => $share->account === Account::TeacherShare && $share->userId === $user)->sum('amountMinor'));

        return $owed - $waiting - $asked;
    }

    /** Everybody with an account. The others wait until they add one. */
    public function approve(PayoutBatch $batch): int
    {
        return DB::transaction(function () use ($batch): int {
            $batch = PayoutBatch::lockForUpdate()->findOrFail($batch->id);
            $payouts = $batch->payouts()->where('status', PayoutStatus::Scheduled)->lockForUpdate()->get();
            $accounts = PayoutAccount::whereIn('user_id', $payouts->pluck('user_id'))->get()->keyBy('user_id');
            $approved = 0;

            foreach ($payouts as $payout) {
                $account = $accounts[$payout->user_id] ?? null;
                // A refund since the batch was made lowers the amount.
                $amount = min($payout->amount_minor, $this->payable($payout->user_id, $payout));

                if ($account !== null && $amount > 0) {
                    $payout->update([...$account->only(PayoutAccount::DETAILS), 'amount_minor' => $amount, 'status' => PayoutStatus::Approved]);
                    $approved++;
                }
            }

            if ($approved === 0) {
                throw new ApiException('no_payouts_ready', 409);
            }

            $batch->update(['approved_by' => auth()->id(), 'approved_at' => now()]);
            AuditLog::record('payouts.approved', $batch, ['count' => $approved]);

            return $approved;
        });
    }

    public function hold(Payout $payout, string $reason): void
    {
        $this->move($payout, [PayoutStatus::Scheduled, PayoutStatus::Approved], ['status' => PayoutStatus::Held, 'hold_reason' => $reason]);
        AuditLog::record('payout.held', $payout, ['reason' => $reason]);
    }

    public function release(Payout $payout): void
    {
        $this->move($payout, [PayoutStatus::Held], ['status' => PayoutStatus::Scheduled, 'hold_reason' => null]);
        AuditLog::record('payout.released', $payout);
    }

    /** After the bank or the wallet confirmed the transfer. */
    public function markSent(Payout $payout): void
    {
        DB::transaction(function () use ($payout): void {
            $payout = Payout::with('user')->lockForUpdate()->findOrFail($payout->id);

            if ($payout->status !== PayoutStatus::Approved) {
                throw new ApiException('payout_changed', 409);
            }

            $payout->update(['status' => PayoutStatus::Sent, 'sent_at' => now()]);
            $this->ledger->post('payout', "payout:{$payout->id}", 'BDT', [
                [Account::TeacherShare, $payout->amount_minor, $payout->user_id],
                [Account::of($payout->method), -$payout->amount_minor, null],
            ]);
            AuditLog::record('payout.sent', $payout, ['amount' => $payout->amount_minor]);
            $this->notifier->send($payout->user, NoticeEvent::PayoutSent, [
                'amount' => number_format($payout->amount_minor / 100), 'reference' => $payout->reference(),
            ], true);
        });
    }

    /** @param array{method: string, name: string, number: string, bank_name?: string|null, branch?: string|null, routing?: string|null} $data */
    public function saveAccount(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data): void {
            $bank = $data['method'] === PaymentMethod::Bank->value;
            $account = PayoutAccount::updateOrCreate(['user_id' => $user->id], [
                ...$data, 'bank_name' => $bank ? $data['bank_name'] : null, 'branch' => $bank ? $data['branch'] ?? null : null,
                'routing' => $bank ? $data['routing'] ?? null : null,
            ]);
            AuditLog::record('payout_account.changed', $account, ['method' => $data['method']]);
            $this->notifier->send($user, NoticeEvent::PayoutAccountChanged, [], true);
        });
    }

    /**
     * @param  list<PayoutStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(Payout $payout, array $from, array $values): void
    {
        if (Payout::whereKey($payout->id)->whereIn('status', $from)->update($values) === 0) {
            throw new ApiException('payout_changed', 409);
        }
    }
}
