<?php

namespace App\Integrations\Payments;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Support\Facades\Cache;

/** Stands in for the real gateways: a page of our own asks what should happen. */
class TestGateway implements PaymentGateway
{
    public function start(Payment $payment, string $returnUrl): StartedPayment
    {
        $page = config('ilm.site_url')."/checkout/{$payment->order->reference}/test";

        return new StartedPayment("{$page}?payment={$payment->key}", "TEST-{$payment->id}");
    }

    public function check(Payment $payment, array $callback = []): PaymentResult
    {
        // The real gateways remember the result too.
        $memory = "test-payment:{$payment->key}";
        $result = $callback['result'] ?? Cache::get($memory, 'pending');
        Cache::put($memory, $result, now()->addDay());

        return match ($result) {
            'paid' => PaymentResult::paid("TESTTX{$payment->id}", $payment->amount_minor, $payment->currency),
            'failed' => PaymentResult::failed('declined'),
            default => PaymentResult::pending(),
        };
    }

    public function refund(Payment $payment, Refund $refund): string
    {
        return "TESTRF{$refund->id}";
    }
}
