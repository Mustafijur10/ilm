<?php

use App\Domain\Accounts\Enums\Role;
use App\Models\OtpCode;

beforeEach(function (): void {
    $this->sms = fakeSms();
    $this->user = person(Role::Guardian, ['phone' => '+8801712345421', 'email' => 'a@example.com']);
});

function verifyCode(string $code)
{
    return test()->postJson('/api/v1/auth/otp/verify', ['code' => $code]);
}

it('logs in with a code', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421'])->assertOk();
    verifyCode($this->sms->lastCode())->assertOk()->assertJsonPath('data.next', 'home');

    $this->assertAuthenticatedAs($this->user, 'web');
});

it('stores codes only as hashes and uses them once', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421']);
    $code = $this->sms->lastCode();

    expect(OtpCode::sole()->code_hash)->not->toContain($code);
    verifyCode($code)->assertOk();
    verifyCode($code)->assertUnprocessable()->assertJsonPath('code', 'code_expired');
});

it('refuses a code after five minutes', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421']);
    $this->travel(5)->minutes();

    verifyCode($this->sms->lastCode())->assertJsonPath('code', 'code_expired');
});

it('stops after five wrong codes, even when the next one is right', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421']);
    $code = $this->sms->lastCode();

    foreach ([4, 3, 2, 1, 0] as $left) {
        verifyCode(wrongCode($code))->assertJsonPath('code', 'code_wrong')->assertJsonPath('attempts_left', $left);
    }
    verifyCode($code)->assertJsonPath('code', 'code_expired');
    $this->assertGuest('web');
});

it('waits 45 seconds between codes and allows three an hour', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421'])->assertOk();
    $first = $this->sms->lastCode();
    $this->postJson('/api/v1/auth/otp/resend')->assertTooManyRequests()->assertJsonPath('code', 'code_just_sent');

    $this->travel(46)->seconds();
    $this->postJson('/api/v1/auth/otp/resend')->assertOk();
    $this->travel(46)->seconds();
    // Email and phone share one limit, because the SMS goes to the same person.
    $this->postJson('/api/v1/auth/otp/send', ['login' => 'a@example.com'])->assertOk();
    $this->travel(46)->seconds();
    $this->postJson('/api/v1/auth/otp/resend')->assertTooManyRequests()->assertJsonPath('code', 'too_many_codes');

    expect($this->sms->messages)->toHaveCount(3);
    if ($first !== $this->sms->lastCode()) {
        verifyCode($first)->assertJsonPath('code', 'code_wrong');
    }
    $this->travel(1)->hours();
    $this->postJson('/api/v1/auth/otp/resend')->assertOk();
});

it('behaves the same for a number without an account', function (string $address): void {
    $known = $this->postJson($address, ['login' => '01712345421'])->assertOk()->json();
    $unknown = $this->postJson($address, ['login' => '01799999999'])->assertOk()->json();

    expect($unknown)->toBe($known)->and($this->sms->messages)->toHaveCount(1);
    $this->getJson('/api/v1/auth/otp')->assertJsonPath('data.challenge.sent_to', '+880 17•• ••• 999');
    verifyCode('123456')->assertUnprocessable();
})->with(['/api/v1/auth/otp/send', '/api/v1/auth/password/forgot']);

it('does not reveal the number behind an email', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => 'a@example.com'])->assertOk();

    $this->getJson('/api/v1/auth/otp')->assertJsonPath('data.challenge.sent_to', null);
});

it('works only in the browser that asked for the code', function (): void {
    $this->postJson('/api/v1/auth/otp/send', ['login' => '01712345421']);
    $this->flushSession();

    verifyCode($this->sms->lastCode())->assertJsonPath('code', 'code_expired');
});

it('never sends staff a login or reset code', function (string $address): void {
    person(Role::Finance, ['phone' => '+8801811111111']);
    $this->postJson($address, ['login' => '01811111111'])->assertOk();

    expect($this->sms->messages)->toBeEmpty();
})->with(['/api/v1/auth/otp/send', '/api/v1/auth/password/forgot']);
