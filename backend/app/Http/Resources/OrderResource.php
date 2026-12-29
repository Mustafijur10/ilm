<?php

namespace App\Http\Resources;

use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Settings\Settings;
use App\Integrations\Payments\Gateways;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order as its payer sees it.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $settings = app(Settings::class);
        $closed = $this->status === OrderStatus::Pending && $this->expires_at?->isPast();
        // A receipt is about the payment that counted, not the last try.
        $payment = $this->payments->sortBy('id')->firstWhere('status', PaymentStatus::Paid) ?? $this->payments->sortBy('id')->last();
        $refund = $this->refunds->sortBy('id')->last();

        return [
            ...$this->only([
                'reference', 'kind', 'currency', 'price_minor', 'discount_minor', 'credit_minor', 'total_minor', 'refunded_minor',
                'paid_at', 'expires_at',
            ]),
            'status' => $closed ? OrderStatus::Expired : $this->status,
            'title' => $this->title(),
            'details' => $this->details(),
            'payer' => $this->user->name,
            'coupon' => $this->coupon?->code,
            'allows_coupon' => $this->kind->allowsDiscounts(),
            'methods' => array_values(array_filter(PaymentMethod::for($this->currency), app(Gateways::class)->isReady(...))),
            'bank' => collect($settings->group('payments'))->only(['bank_name', 'bank_account_name', 'bank_account_number', 'bank_routing']),
            'payment' => $payment === null ? null : $this->payment($payment),
            'refund' => $refund === null ? null : [
                ...$refund->only(['status', 'amount_minor', 'reason', 'answer']), 'reference' => $refund->reference(),
            ],
            // The payment sent a first login: the payer sets a password next.
            'login_sent' => in_array($this->kind, [OrderKind::ClassMonth, OrderKind::Consultation], true) && $this->user->must_change_password,
            'next' => $this->kind->sale()->path($this->resource),
        ];
    }

    /** @return array<string, mixed> */
    private function payment(Payment $payment): array
    {
        return $payment->only(['method', 'status', 'failure', 'gateway_transaction', 'bank_reference', 'paid_at']);
    }
}
