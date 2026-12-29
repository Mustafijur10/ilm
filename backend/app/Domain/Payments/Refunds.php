<?php

namespace App\Domain\Payments;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Credit;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Support\Facades\DB;

/** Money goes back only the way it came, and never more than was paid. */
final readonly class Refunds
{
    public function __construct(private Ledger $ledger, private Notifier $notifier) {}

    /** The payer asks, staff decide. */
    public function request(Order $order, string $reason, ?string $note): Refund
    {
        return DB::transaction(function () use ($order, $reason, $note): Refund {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $payment = $this->paymentOf($order);
            $left = $order->total_minor - $order->refunded_minor;

            if ($order->status !== OrderStatus::Paid || $payment === null || $left <= 0) {
                throw new ApiException('nothing_to_refund', 409);
            }

            if ($order->refunds()->where('status', RefundStatus::Open)->exists()) {
                throw new ApiException('refund_open', 409);
            }

            return $this->create($payment, $left, $reason, $note, auth()->id());
        });
    }

    /** @param int|null $amountMinor Less than asked for, when only a part is refunded. */
    public function approve(Refund $refund, ?int $amountMinor = null): void
    {
        DB::transaction(function () use ($refund, $amountMinor): void {
            $refund = $this->lockOpen($refund);
            $amount = $amountMinor ?? $refund->amount_minor;
            $order = Order::with('user')->lockForUpdate()->findOrFail($refund->order_id);

            if ($amount < 1 || $amount > $order->total_minor - $order->refunded_minor) {
                throw new ApiException('refund_too_much', 409);
            }

            $refund->update([
                'amount_minor' => $amount, 'status' => RefundStatus::Approved, 'decided_by' => auth()->id(), 'decided_at' => now(),
            ]);
            AuditLog::record('refund.approved', $refund, ['amount' => $amount]);
            $order->refunded_minor += $amount;
            $full = $order->refunded_minor === $order->total_minor;
            $order->status = $full ? OrderStatus::Refunded : OrderStatus::Paid;
            $order->save();

            $sale = $order->kind->sale();
            $this->ledger->post('refund', "refund:{$refund->id}", $order->currency, [
                ...array_map(fn ($share): array => [$share->account, $share->amountMinor, $share->userId], $sale->split($order, $amount)),
                [Account::of($refund->payment->method), -$amount, null],
            ], $order);

            if ($full && $order->credit_minor > 0) {
                Credit::create([
                    'user_id' => $order->user_id, 'amount_minor' => $order->credit_minor, 'reason' => 'returned', 'order_id' => $order->id,
                ]);
            }

            $sale->refunded($order, $full);
            $this->notifier->send($order->user, NoticeEvent::RefundApproved, ['order' => $order->reference]);
            SendRefund::dispatch($refund->id)->afterCommit();
        });
    }

    public function decline(Refund $refund, string $answer): void
    {
        DB::transaction(function () use ($refund, $answer): void {
            $refund = $this->lockOpen($refund);
            $refund->update([
                'status' => RefundStatus::Declined, 'answer' => $answer, 'decided_by' => auth()->id(), 'decided_at' => now(),
            ]);
            AuditLog::record('refund.declined', $refund);
            $this->notifier->send($refund->order->user, NoticeEvent::RefundDeclined, ['order' => $refund->order->reference]);
        });
    }

    /**
     * ILM did not deliver, so nobody has to ask.
     *
     * @param  int|null  $amountMinor  Only the part that was not delivered.
     */
    public function returnAll(Order $order, string $reason, ?int $amountMinor = null): void
    {
        DB::transaction(function () use ($order, $reason, $amountMinor): void {
            $payment = $this->paymentOf($order);
            $left = $order->total_minor - $order->refunded_minor;

            if ($order->status !== OrderStatus::Paid) {
                return;
            }

            if ($payment === null || $left <= 0) {
                // Paid with credit alone: only the credit comes back.
                $order->update(['status' => OrderStatus::Refunded]);
                Credit::create([
                    'user_id' => $order->user_id, 'amount_minor' => $order->credit_minor, 'reason' => 'returned', 'order_id' => $order->id,
                ]);
                $order->kind->sale()->refunded($order, true);
                $this->notifier->send($order->user, NoticeEvent::RefundApproved, ['order' => $order->reference]);

                return;
            }

            $open = $order->refunds()->where('status', RefundStatus::Open)->first();
            $this->approve($open ?? $this->create($payment, $left, $reason, null, null), min($left, $amountMinor ?? $left));
        });
    }

    /** A second or late payment. The order itself does not change. */
    public function returnUnwanted(Payment $payment): void
    {
        $refund = $this->create($payment, $payment->amount_minor, 'paid_twice', null, null);
        $refund->update(['status' => RefundStatus::Approved, 'decided_at' => now()]);
        $this->ledger->post('refund', "refund:{$refund->id}", $payment->currency, [
            [Account::ToReturn, $payment->amount_minor, $payment->order->user_id],
            [Account::of($payment->method), -$payment->amount_minor, null],
        ], $payment->order);
        $this->notifier->send($payment->order->user, NoticeEvent::RefundApproved, ['order' => $payment->order->reference]);
        SendRefund::dispatch($refund->id)->afterCommit();
    }

    public function markSent(Refund $refund, string $gatewayReference): void
    {
        $changed = Refund::whereKey($refund->id)->where('status', RefundStatus::Approved)
            ->update(['status' => RefundStatus::Sent, 'gateway_reference' => $gatewayReference, 'sent_at' => now()]);

        if ($changed === 0) {
            throw new ApiException('payment_decided', 409);
        }
    }

    private function create(Payment $payment, int $amount, string $reason, ?string $note, ?int $by): Refund
    {
        return Refund::create([
            'order_id' => $payment->order_id, 'payment_id' => $payment->id, 'amount_minor' => $amount, 'reason' => $reason,
            'note' => $note, 'status' => RefundStatus::Open, 'requested_by' => $by,
        ]);
    }

    private function lockOpen(Refund $refund): Refund
    {
        $locked = Refund::with(['payment', 'order.user'])->lockForUpdate()->findOrFail($refund->id);

        if ($locked->status !== RefundStatus::Open) {
            throw new ApiException('payment_decided', 409);
        }

        return $locked;
    }

    /** The first paid payment paid for the order; a later one was a mistake. */
    private function paymentOf(Order $order): ?Payment
    {
        return $order->payments()->where('status', PaymentStatus::Paid)->oldest('paid_at')->orderBy('id')->first();
    }
}
