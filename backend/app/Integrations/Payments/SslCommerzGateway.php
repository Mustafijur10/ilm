<?php

namespace App\Integrations\Payments;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Cards and online banking through SSLCommerz, API version 4. */
class SslCommerzGateway implements PaymentGateway
{
    public function start(Payment $payment, string $returnUrl): StartedPayment
    {
        $payer = $payment->order->user;
        $answer = $this->send('POST', '/gwprocess/v4/api.php', [
            'total_amount' => PaymentResult::major($payment->amount_minor),
            'currency' => $payment->currency,
            'tran_id' => $payment->key,
            'success_url' => $returnUrl,
            'fail_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'ipn_url' => config('ilm.site_url').'/api/v1/payments/webhooks/sslcommerz',
            'product_name' => $payment->order->title_en,
            'product_category' => $payment->order->kind->value,
            'product_profile' => 'non-physical-goods',
            'shipping_method' => 'NO',
            'cus_name' => $payer->name,
            'cus_email' => $payer->email ?? 'no-email@example.com',
            'cus_phone' => $payer->phone,
            'cus_add1' => 'Not given',
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
        ]);

        if (($answer['status'] ?? null) !== 'SUCCESS' || empty($answer['GatewayPageURL'])) {
            throw new GatewayError('SSLCommerz refused the payment: '.($answer['failedreason'] ?? 'no message'));
        }

        return new StartedPayment($answer['GatewayPageURL'], $answer['sessionkey']);
    }

    public function check(Payment $payment, array $callback = []): PaymentResult
    {
        // Our own number of the payment finds it, whatever the browser brought back.
        $answer = $this->send('GET', '/validator/api/merchantTransIDvalidationAPI.php', ['tran_id' => $payment->key]);
        $tries = collect($answer['element'] ?? []);
        $paid = $tries->first(fn (array $try): bool => in_array($try['status'] ?? null, ['VALID', 'VALIDATED'], true));

        if ($paid !== null) {
            $foreign = ($paid['currency_type'] ?? 'BDT') !== 'BDT';

            return PaymentResult::paid(
                $paid['bank_tran_id'],
                PaymentResult::minor($foreign ? $paid['currency_amount'] : $paid['amount']),
                $foreign ? $paid['currency_type'] : 'BDT',
                $foreign ? null : PaymentResult::minor($paid['amount']) - PaymentResult::minor($paid['store_amount'] ?? $paid['amount']),
            );
        }

        return match ($callback['status'] ?? null) {
            'FAILED' => PaymentResult::failed('declined'),
            'CANCELLED' => PaymentResult::failed('cancelled'),
            default => PaymentResult::pending(),
        };
    }

    public function refund(Payment $payment, Refund $refund): string
    {
        $answer = $this->send('GET', '/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $payment->gateway_transaction,
            'refund_amount' => PaymentResult::major($refund->amount_minor),
            'refund_remarks' => $refund->reason,
            'refe_id' => "RF-{$refund->id}",
        ]);

        if (! in_array($answer['status'] ?? null, ['success', 'processing'], true)) {
            throw new GatewayError('SSLCommerz refused the refund: '.($answer['errorReason'] ?? 'no message'));
        }

        return $answer['refund_ref_id'];
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data): array
    {
        $data += [
            'store_id' => config('services.sslcommerz.store_id'),
            'store_passwd' => config('services.sslcommerz.store_password'),
            'format' => 'json',
        ];

        try {
            $http = Http::baseUrl(config('services.sslcommerz.url'))->timeout(30)->asForm();

            return ($method === 'GET' ? $http->get($path, $data) : $http->post($path, $data))->json() ?? [];
        } catch (ConnectionException $exception) {
            throw new GatewayError('SSLCommerz did not answer.', previous: $exception);
        }
    }
}
