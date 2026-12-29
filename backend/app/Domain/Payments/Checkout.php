<?php

namespace App\Domain\Payments;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\TutorVerification;
use App\Exceptions\ApiException;
use App\Integrations\Payments\GatewayError;
use App\Integrations\Payments\Gateways;
use App\Integrations\Payments\PaymentResult;
use App\Models\AuditLog;
use App\Models\Credit;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Takes money for orders: starts payments and books them once they are certain. */
final readonly class Checkout
{
    private const int PAYING_MINUTES = 20;

    public function __construct(
        private Orders $orders,
        private Gateways $gateways,
        private Ledger $ledger,
        private Refunds $refunds,
        private Settings $settings,
        private Notifier $notifier,
    ) {}

    /** @return string The address where the payer continues. */
    public function payOnline(Order $order, PaymentMethod $method): string
    {
        $payment = $this->open($order, $method, PaymentStatus::Started);

        if ($payment === null) {
            return $this->resultPage($order);
        }

        try {
            // Outside the transaction: a slow gateway must not hold locks.
            $started = $this->gateways->for($method)->start(
                $payment, config('ilm.site_url')."/api/v1/payments/{$payment->key}/return",
            );
        } catch (GatewayError $error) {
            report($error);
            $payment->log('start_failed', ['message' => $error->getMessage()]);
            $payment->update(['status' => PaymentStatus::Failed, 'failure' => 'unavailable']);

            throw new ApiException('gateway_unavailable', 503);
        }

        $payment->update(['gateway_session' => $started->session]);

        return $started->url;
    }

    /** The payer sent money by bank transfer; staff compare it with the statement. */
    public function payByBank(Order $order, string $bankReference, ?UploadedFile $slip): void
    {
        if ($order->payments()->where('status', PaymentStatus::Checking)->exists()) {
            throw new ApiException('already_checking', 409);
        }

        $path = $slip?->store("slips/{$order->id}", TutorVerification::DISK);
        $payment = $this->open($order, PaymentMethod::Bank, PaymentStatus::Checking, [
            'bank_reference' => $bankReference, 'slip_path' => $path ?: null, 'slip_mime' => $slip?->getMimeType(),
        ]);

        // Gives staff time to find it.
        if ($payment !== null) {
            $order->refresh()->update(['expires_at' => now()->addDays(7)]);
        }
    }

    /**
     * Finds out what happened at the gateway. Safe to call any number of times.
     *
     * @param  array<string, mixed>  $callback
     */
    public function check(Payment $payment, array $callback = []): PaymentStatus
    {
        if (! in_array($payment->status, [PaymentStatus::Started, PaymentStatus::Expired, PaymentStatus::Failed], true)
            || $payment->gateway_session === null) {
            return $payment->status;
        }

        $result = $this->gateways->for($payment->method)->check($payment, $callback);

        if ($result->status !== 'pending') {
            $payment->log($result->status, array_filter([
                'transaction' => $result->transaction, 'amount' => $result->amountMinor ?: null, 'failure' => $result->failure,
            ]));
        }

        if ($result->status === 'paid') {
            $this->book($payment, $result);
        } elseif ($result->status === 'failed') {
            Payment::whereKey($payment->id)->where('status', PaymentStatus::Started)
                ->update(['status' => PaymentStatus::Failed, 'failure' => $result->failure]);
        }

        return $payment->refresh()->status;
    }

    /** Staff found the transfer on the bank statement. */
    public function confirmBank(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $locked = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== PaymentStatus::Checking) {
                throw new ApiException('payment_decided', 409);
            }

            $locked->update(['confirmed_by' => auth()->id()]);
            AuditLog::record('payment.confirmed', $locked);
            $this->settle($locked, $locked->order_id, null, 0);
        });
    }

    public function rejectBank(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $changed = Payment::whereKey($payment->id)->where('status', PaymentStatus::Checking)
                ->update(['status' => PaymentStatus::Failed, 'failure' => 'not_received', 'confirmed_by' => auth()->id()]);

            if ($changed === 0) {
                throw new ApiException('payment_decided', 409);
            }

            AuditLog::record('payment.rejected', $payment);
            $payment->order->update(['expires_at' => now()->addHours(config('ilm.payments.order_hours'))]);
            $this->notifier->send($payment->order->user, NoticeEvent::PaymentNotFound, ['order' => $payment->order->reference]);
        });
    }

    /** Someone paid at the office. */
    public function takeCash(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $payment = $this->open($order, PaymentMethod::Cash, PaymentStatus::Checking, ['confirmed_by' => auth()->id()]);

            if ($payment !== null) {
                AuditLog::record('payment.cash', $payment);
                $this->settle($payment, $order->id, null, 0);
            }
        });
    }

    /**
     * Null when nothing is left to pay: then the order is done at once.
     *
     * @param  array<string, mixed>  $extra
     */
    private function open(Order $order, PaymentMethod $method, PaymentStatus $status, array $extra = []): ?Payment
    {
        return DB::transaction(function () use ($order, $method, $status, $extra): ?Payment {
            $order = $this->orders->lockPending($order);

            if (! $order->kind->sale()->canDeliver($order)) {
                throw new ApiException('order_closed', 409);
            }

            $this->orders->price($order);

            if ($order->total_minor === 0) {
                $this->complete($order);

                return null;
            }

            // Nobody loses the order while typing a PIN.
            if ($order->expires_at?->lt(now()->addMinutes(self::PAYING_MINUTES))) {
                $order->update(['expires_at' => now()->addMinutes(self::PAYING_MINUTES)]);
            }

            return $order->payments()->create([
                'key' => (string) Str::uuid(),
                'method' => $method,
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'status' => $status,
                ...$extra,
            ]);
        });
    }

    private function book(Payment $payment, PaymentResult $result): void
    {
        if ($result->amountMinor !== $payment->amount_minor || $result->currency !== $payment->currency) {
            // Somebody has to look: the gateway and we disagree about the amount.
            $payment->log('wrong_amount', ['amount' => $result->amountMinor, 'currency' => $result->currency]);
            $payment->update(['status' => PaymentStatus::Failed, 'failure' => 'wrong_amount']);
            report(new GatewayError("Payment {$payment->id} came with another amount."));

            return;
        }

        $fee = $result->feeMinor
            ?? intdiv($payment->amount_minor * $this->settings->get("payments.{$payment->method->value}_fee_basis_points") + 5000, 10000);

        DB::transaction(fn () => $this->settle(
            Payment::lockForUpdate()->findOrFail($payment->id), $payment->order_id, $result->transaction, $fee,
        ));
    }

    /** Marks a locked payment as paid and hands over what was bought. */
    private function settle(Payment $payment, int $orderId, ?string $transaction, int $fee): void
    {
        if ($payment->status === PaymentStatus::Paid) {
            return;
        }

        $order = Order::with('user')->lockForUpdate()->findOrFail($orderId);
        $payment->update([
            'status' => PaymentStatus::Paid, 'gateway_transaction' => $transaction, 'fee_minor' => $fee, 'failure' => null, 'paid_at' => now(),
        ]);
        $wanted = in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true)
            && $order->total_minor === $payment->amount_minor
            && $order->kind->sale()->canDeliver($order);
        $shares = $wanted
            ? array_map(fn ($share): array => [$share->account, -$share->amountMinor, $share->userId], $order->kind->sale()->split($order, $payment->amount_minor))
            : [[Account::ToReturn, -$payment->amount_minor, $order->user_id]];

        $this->ledger->post('payment', "payment:{$payment->id}", $payment->currency, [
            [Account::of($payment->method), $payment->amount_minor - $fee, null],
            [Account::GatewayFees, $fee, null],
            ...$shares,
        ], $order);

        if ($wanted) {
            $this->complete($order);
        } else {
            // Paid twice, or too late to deliver.
            $this->refunds->returnUnwanted($payment);
        }
    }

    private function complete(Order $order): void
    {
        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now(), 'expires_at' => null]);
        $order->coupon()->increment('used');

        if ($order->credit_minor > 0) {
            Credit::create([
                'user_id' => $order->user_id, 'amount_minor' => -$order->credit_minor, 'reason' => 'spent', 'order_id' => $order->id,
            ]);
        }

        $order->kind->sale()->paid($order);
        $this->notifier->send($order->user, NoticeEvent::PaymentReceived, ['order' => $order->reference]);
    }

    private function resultPage(Order $order): string
    {
        return config('ilm.site_url')."/checkout/{$order->reference}/result";
    }
}
