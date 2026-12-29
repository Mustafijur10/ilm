<?php

namespace App\Integrations\Payments;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Nagad's web checkout, API version 0.2.0. Messages are encrypted and signed with RSA keys. */
class NagadGateway implements PaymentGateway
{
    private const string TAKA = '050';

    public function start(Payment $payment, string $returnUrl): StartedPayment
    {
        $merchant = config('services.nagad.merchant_id');
        $order = $this->orderId($payment);
        $time = now('Asia/Dhaka')->format('YmdHis');
        $first = $this->send('POST', "check-out/initialize/{$merchant}/{$order}", [
            'dateTime' => $time,
            ...$this->seal(['merchantId' => $merchant, 'datetime' => $time, 'orderId' => $order, 'challenge' => Str::random(40)]),
        ]);

        if (empty($first['sensitiveData'])) {
            throw new GatewayError('Nagad refused the payment: '.($first['message'] ?? 'no message'));
        }

        $secret = $this->open($first['sensitiveData']);
        $answer = $this->send('POST', "check-out/complete/{$secret['paymentReferenceId']}", [
            ...$this->seal([
                'merchantId' => $merchant,
                'orderId' => $order,
                'currencyCode' => self::TAKA,
                'amount' => PaymentResult::major($payment->amount_minor),
                'challenge' => $secret['challenge'],
            ]),
            'merchantCallbackURL' => $returnUrl,
        ]);

        if (($answer['status'] ?? null) !== 'Success' || empty($answer['callBackUrl'])) {
            throw new GatewayError('Nagad refused the payment: '.($answer['message'] ?? 'no message'));
        }

        return new StartedPayment($answer['callBackUrl'], $secret['paymentReferenceId']);
    }

    public function check(Payment $payment, array $callback = []): PaymentResult
    {
        $answer = $this->send('GET', "verify/payment/{$payment->gateway_session}");

        if (($answer['orderId'] ?? $this->orderId($payment)) !== $this->orderId($payment)) {
            throw new GatewayError('Nagad answered about another payment.');
        }

        return match ($answer['status'] ?? null) {
            'Success' => PaymentResult::paid($answer['issuerPaymentRefNo'], PaymentResult::minor($answer['amount']), 'BDT'),
            'Aborted', 'Cancelled' => PaymentResult::failed('cancelled'),
            'Failed', 'InvalidRequest', 'Fraud' => PaymentResult::failed('declined'),
            default => PaymentResult::pending(),
        };
    }

    /** Merchants return money in Nagad's own panel. */
    public function refund(Payment $payment, Refund $refund): null
    {
        return null;
    }

    /** Nagad allows only letters and digits here. */
    private function orderId(Payment $payment): string
    {
        return 'ILM'.str_pad((string) $payment->id, 8, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, string>  $data
     * @return array{sensitiveData: string, signature: string}
     */
    private function seal(array $data): array
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR);

        if (! openssl_public_encrypt($json, $sealed, $this->key('public_key', 'PUBLIC'))
            || ! openssl_sign($json, $signature, $this->key('private_key', 'RSA PRIVATE'), OPENSSL_ALGO_SHA256)) {
            throw new GatewayError('The Nagad keys do not work.');
        }

        return ['sensitiveData' => base64_encode($sealed), 'signature' => base64_encode($signature)];
    }

    /** @return array<string, string> */
    private function open(string $sealed): array
    {
        if (! openssl_private_decrypt(base64_decode($sealed), $json, $this->key('private_key', 'RSA PRIVATE'))) {
            throw new GatewayError('Nagad sent something we cannot read.');
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /** Nagad hands out keys as one long line. */
    private function key(string $name, string $kind): string
    {
        return "-----BEGIN {$kind} KEY-----\n".chunk_split(config("services.nagad.{$name}"), 64, "\n")."-----END {$kind} KEY-----";
    }

    /**
     * @param  array<string, string>  $body
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $body = []): array
    {
        try {
            $http = Http::baseUrl(config('services.nagad.url').'/api/dfs')->timeout(30)->asJson()->acceptJson()->withHeaders([
                'X-KM-Api-Version' => 'v-0.2.0',
                'X-KM-IP-V4' => request()->ip() ?? '127.0.0.1',
                'X-KM-Client-Type' => 'PC_WEB',
            ]);

            return ($method === 'GET' ? $http->get($path) : $http->post($path, $body))->json() ?? [];
        } catch (ConnectionException $exception) {
            throw new GatewayError('Nagad did not answer.', previous: $exception);
        }
    }
}
