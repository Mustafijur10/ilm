<?php

namespace App\Integrations\Payments;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** bKash "Checkout (URL based)" with the tokenized API, version 1.2.0-beta. */
class BkashGateway implements PaymentGateway
{
    private const string OK = '0000';

    public function start(Payment $payment, string $returnUrl): StartedPayment
    {
        $answer = $this->call('create', [
            'mode' => '0011',
            'payerReference' => (string) $payment->order->user_id,
            'callbackURL' => $returnUrl,
            'amount' => PaymentResult::major($payment->amount_minor),
            'currency' => $payment->currency,
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->order->reference.'-'.$payment->id,
        ]);

        if (($answer['statusCode'] ?? null) !== self::OK || empty($answer['bkashURL'])) {
            throw new GatewayError('bKash refused the payment: '.($answer['statusMessage'] ?? 'no message'));
        }

        return new StartedPayment($answer['bkashURL'], $answer['paymentID']);
    }

    public function check(Payment $payment, array $callback = []): PaymentResult
    {
        // "Execute" takes the money, so it runs only when the payer approved.
        if (($callback['status'] ?? null) === 'success') {
            $executed = $this->call('execute', ['paymentID' => $payment->gateway_session]);

            if (($executed['transactionStatus'] ?? null) === 'Completed') {
                return $this->paid($executed);
            }
        }

        // Also right after "execute": its answer can get lost on the way.
        $state = $this->call('payment/status', ['paymentID' => $payment->gateway_session]);

        return match (true) {
            ($state['transactionStatus'] ?? null) === 'Completed' => $this->paid($state),
            in_array($callback['status'] ?? null, ['cancel', 'failure'], true) => PaymentResult::failed($callback['status'] === 'cancel' ? 'cancelled' : 'declined'),
            default => PaymentResult::pending(),
        };
    }

    public function refund(Payment $payment, Refund $refund): string
    {
        $answer = $this->call('payment/refund', [
            'paymentID' => $payment->gateway_session,
            'trxID' => $payment->gateway_transaction,
            'amount' => PaymentResult::major($refund->amount_minor),
            'sku' => $payment->order->reference,
            'reason' => $refund->reason,
        ]);

        if (($answer['transactionStatus'] ?? null) !== 'Completed') {
            throw new GatewayError('bKash refused the refund: '.($answer['statusMessage'] ?? 'no message'));
        }

        return $answer['refundTrxID'];
    }

    /** @param array<string, mixed> $answer */
    private function paid(array $answer): PaymentResult
    {
        return PaymentResult::paid($answer['trxID'], PaymentResult::minor($answer['amount']), $answer['currency'] ?? 'BDT');
    }

    /**
     * @param  array<string, string|null>  $body
     * @return array<string, mixed>
     */
    private function call(string $path, array $body): array
    {
        try {
            return Http::baseUrl(config('services.bkash.url').'/tokenized/checkout')->timeout(30)->asJson()->acceptJson()
                ->withHeaders(['authorization' => $this->token(), 'x-app-key' => config('services.bkash.app_key')])
                ->post($path, $body)->json() ?? [];
        } catch (ConnectionException $exception) {
            throw new GatewayError('bKash did not answer.', previous: $exception);
        }
    }

    /** One token works for an hour, and bKash limits how often we may ask for one. */
    private function token(): string
    {
        return Cache::remember('bkash-token', now()->addMinutes(50), function (): string {
            $answer = Http::timeout(30)->asJson()->acceptJson()
                ->withHeaders(['username' => config('services.bkash.username'), 'password' => config('services.bkash.password')])
                ->post(config('services.bkash.url').'/tokenized/checkout/token/grant', [
                    'app_key' => config('services.bkash.app_key'),
                    'app_secret' => config('services.bkash.app_secret'),
                ])->json();

            return $answer['id_token'] ?? throw new GatewayError('bKash gave no token.');
        });
    }
}
