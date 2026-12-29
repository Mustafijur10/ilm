<?php

namespace App\Integrations\Payments;

use App\Models\Payment;
use App\Models\Refund;

interface PaymentGateway
{
    /** Registers the payment. The payer then continues at the returned address. */
    public function start(Payment $payment, string $returnUrl): StartedPayment;

    /**
     * Asks the gateway itself what happened. Never trust the browser: the
     * callback only holds hints such as a validation number.
     *
     * @param  array<string, mixed>  $callback
     */
    public function check(Payment $payment, array $callback = []): PaymentResult;

    /** The refund's reference, or null when staff must do it in the gateway's own panel. */
    public function refund(Payment $payment, Refund $refund): ?string;
}
