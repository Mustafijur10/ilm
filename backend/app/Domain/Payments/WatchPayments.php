<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Integrations\Payments\GatewayError;
use App\Integrations\Payments\Gateways;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Settlement;
use Carbon\CarbonImmutable;

/** Finishes what payers left open, and compares our books with the gateways. */
final readonly class WatchPayments
{
    public function __construct(private Checkout $checkout, private Gateways $gateways) {}

    /** People close the browser after paying. Then nobody tells us, so we ask. */
    public function finishOpen(): void
    {
        Payment::where('status', PaymentStatus::Started)->where('created_at', '<', now()->subMinutes(10))
            ->oldest('id')->limit(200)->get()
            ->each(function (Payment $payment): void {
                try {
                    $status = $this->checkout->check($payment);
                } catch (GatewayError $error) {
                    report($error);

                    return;
                }

                if ($status === PaymentStatus::Started && $payment->created_at->lt(now()->subDay())) {
                    $payment->update(['status' => PaymentStatus::Expired]);
                }
            });

        Order::where('status', OrderStatus::Pending)->where('expires_at', '<', now())
            ->whereDoesntHave('payments', fn ($query) => $query->whereIn('status', [PaymentStatus::Started, PaymentStatus::Checking]))
            ->update(['status' => OrderStatus::Expired]);
    }

    /** Asks each gateway again about every payment of one day in Bangladesh. */
    public function match(CarbonImmutable $day): void
    {
        $from = $day->setTimezone('Asia/Dhaka')->startOfDay()->utc();

        foreach (PaymentMethod::cases() as $method) {
            $payments = Payment::with('order')->where('method', $method)->where('status', PaymentStatus::Paid)
                ->whereBetween('paid_at', [$from, $from->addDay()->subSecond()])->get();

            if (! $method->isOnline() || $payments->isEmpty()) {
                continue;
            }

            $wrong = $payments->reject($this->isConfirmed(...));
            Settlement::updateOrCreate(['method' => $method, 'day' => $day->setTimezone('Asia/Dhaka')->toDateString()], [
                'payments' => $payments->count(),
                'amount_minor' => $payments->sum('amount_minor'),
                'mismatches' => $wrong->count(),
                'to_check' => $wrong->pluck('order.reference')->values()->all() ?: null,
            ]);
        }
    }

    private function isConfirmed(Payment $payment): bool
    {
        try {
            $result = $this->gateways->for($payment->method)->check($payment);

            return $result->status === 'paid' && $result->amountMinor === $payment->amount_minor
                && $result->transaction === $payment->gateway_transaction;
        } catch (GatewayError) {
            return false;
        }
    }
}
