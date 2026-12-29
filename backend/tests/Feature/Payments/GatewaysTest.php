<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\AssistedMatching;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Integrations\Payments\BkashGateway;
use App\Integrations\Payments\Gateways;
use App\Integrations\Payments\NagadGateway;
use App\Integrations\Payments\SslCommerzGateway;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Requirement;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function paymentAt(string $method, ?string $session = 'SESSION'): Payment
{
    $requirement = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => person(Role::Guardian)->id]);
    $order = app(AssistedMatching::class)->buy($requirement, Package::firstWhere('slug', 'matching-plus'));

    return $order->payments()->create([
        'key' => fake()->uuid(), 'method' => $method, 'amount_minor' => 49900, 'currency' => 'BDT', 'status' => 'started', 'gateway_session' => $session,
    ])->refresh();
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'ilm.payments.driver' => 'live',
        'services.bkash' => ['url' => 'https://bkash.test', 'username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's'],
        'services.sslcommerz' => ['url' => 'https://ssl.test', 'store_id' => 'shop', 'store_password' => 'secret'],
        'services.nagad' => ['url' => 'https://nagad.test', 'merchant_id' => null, 'public_key' => null, 'private_key' => null],
    ]);
});

it('offers only gateways whose keys are filled in', function (): void {
    $ready = array_filter(PaymentMethod::cases(), app(Gateways::class)->isReady(...));
    expect(array_column($ready, 'value'))->toBe(['bkash', 'card', 'bank', 'cash']);
});

it('pays and refunds with bKash', function (): void {
    $payment = paymentAt('bkash');
    $done = ['transactionStatus' => 'Completed', 'trxID' => 'BKX7', 'amount' => '499.00', 'currency' => 'BDT'];
    Http::fake([
        '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
        '*/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'P1', 'bkashURL' => 'https://bkash.test/go']),
        '*/execute' => Http::response($done),
        '*/payment/refund' => Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RBK']),
    ]);
    $gateway = app(BkashGateway::class);

    expect($gateway->start($payment, 'https://ilm.test/back'))->url->toBe('https://bkash.test/go')->session->toBe('P1')
        ->and($gateway->check($payment, ['status' => 'success']))->status->toBe('paid')->transaction->toBe('BKX7')->amountMinor->toBe(49900)
        ->and($gateway->refund($payment, new Refund(['amount_minor' => 10050, 'reason' => 'other'])))->toBe('RBK');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/create')
        && $request['amount'] === '499.00' && $request->hasHeader('authorization', 'TOKEN'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/refund') && $request['amount'] === '100.50');
});

it('asks bKash again when the answer to "execute" was lost', function (): void {
    Http::fake([
        '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
        '*/execute' => Http::response('', 504),
        '*/payment/status' => Http::response(['transactionStatus' => 'Completed', 'trxID' => 'BKX8', 'amount' => '499']),
    ]);
    expect(app(BkashGateway::class)->check(paymentAt('bkash'), ['status' => 'success'])->transaction)->toBe('BKX8');
});

it('does not take money at bKash that the payer did not approve', function (): void {
    Http::fake([
        '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
        '*/payment/status' => Http::response(['transactionStatus' => 'Initiated']),
    ]);
    expect(app(BkashGateway::class)->check(paymentAt('bkash'), ['status' => 'cancel']))->status->toBe('failed')->failure->toBe('cancelled');
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/execute'));
});

it('pays by card with SSLCommerz', function (): void {
    $payment = paymentAt('card');
    Http::fake([
        '*/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'sessionkey' => 'K1', 'GatewayPageURL' => 'https://ssl.test/go']),
        '*/validator/*' => Http::response(['element' => [
            ['status' => 'FAILED'],
            ['status' => 'VALID', 'amount' => '499.00', 'store_amount' => '487.52', 'currency_type' => 'BDT', 'bank_tran_id' => 'B9'],
        ]]),
    ]);
    $gateway = app(SslCommerzGateway::class);

    expect($gateway->start($payment, 'https://ilm.test/back')->url)->toBe('https://ssl.test/go')
        // The browser claims a failure, but SSLCommerz itself says paid.
        ->and($gateway->check($payment, ['status' => 'FAILED']))->status->toBe('paid')->transaction->toBe('B9')->feeMinor->toBe(1148);
    $this->postJson('/api/v1/payments/webhooks/sslcommerz', ['tran_id' => $payment->key, 'status' => 'VALID'])->assertNoContent();
    expect($payment->fresh()->status->value)->toBe('paid');
});

it('encrypts and signs what it sends to Nagad', function (): void {
    $pair = function (): array {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'config' => dirname(PHP_BINARY).'/extras/ssl/openssl.cnf']);
        openssl_pkey_export($key, $private, null, ['config' => dirname(PHP_BINARY).'/extras/ssl/openssl.cnf']);
        $line = fn (string $pem): string => preg_replace('/-----[^-]+-----|\s/', '', $pem);

        return [$line($private), $line(openssl_pkey_get_details($key)['key']), openssl_pkey_get_details($key)['key'], $private];
    };
    [$ourPrivate, , $ourPublicPem] = $pair();
    [, $nagadPublic, , $nagadPrivatePem] = $pair();
    config(['services.nagad' => ['url' => 'https://nagad.test', 'merchant_id' => 'M1', 'public_key' => $nagadPublic, 'private_key' => $ourPrivate]]);
    $payment = paymentAt('nagad', 'REF1');
    openssl_public_encrypt(json_encode(['paymentReferenceId' => 'REF1', 'challenge' => 'C']), $sealed, $ourPublicPem);
    Http::fake([
        '*/initialize/*' => Http::response(['sensitiveData' => base64_encode($sealed)]),
        '*/complete/REF1' => function (Request $request) use ($nagadPrivatePem, $ourPublicPem) {
            openssl_private_decrypt(base64_decode($request['sensitiveData']), $json, $nagadPrivatePem);
            expect(json_decode($json, true))->toMatchArray(['amount' => '499.00', 'challenge' => 'C'])
                ->and(openssl_verify($json, base64_decode($request['signature']), $ourPublicPem, OPENSSL_ALGO_SHA256))->toBe(1);

            return Http::response(['status' => 'Success', 'callBackUrl' => 'https://nagad.test/go']);
        },
        '*/verify/payment/REF1' => Http::response(['status' => 'Success', 'amount' => '499', 'issuerPaymentRefNo' => 'N5']),
    ]);
    $gateway = app(NagadGateway::class);

    expect($gateway->start($payment, 'https://ilm.test/back'))->url->toBe('https://nagad.test/go')->session->toBe('REF1')
        ->and($gateway->check($payment))->status->toBe('paid')->transaction->toBe('N5');
});
