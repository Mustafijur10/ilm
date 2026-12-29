<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Enums\RefundStatus;
use App\Integrations\Payments\Gateways;
use App\Models\Refund;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends approved money back. It runs only once: after an unclear answer a second
 * try could pay twice, so staff look at the gateway and finish it by hand.
 */
final class SendRefund implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(private readonly int $refundId) {}

    public function handle(Gateways $gateways, Refunds $refunds): void
    {
        $refund = Refund::with('payment.order')->find($this->refundId);

        if ($refund === null || $refund->status !== RefundStatus::Approved || ! $refund->payment->method->isOnline()) {
            return;
        }

        $refund->payment->log('refund_started', ['refund' => $refund->id, 'amount' => $refund->amount_minor]);
        $reference = $gateways->for($refund->payment->method)->refund($refund->payment, $refund);

        if ($reference !== null) {
            $refunds->markSent($refund, $reference);
        }
    }
}
