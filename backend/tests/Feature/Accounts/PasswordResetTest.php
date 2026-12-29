<?php

use App\Domain\Accounts\Enums\Role;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->sms = fakeSms();
    $this->user = person(Role::Guardian, ['phone' => '+8801712345421']);
    $this->new = ['password' => 'brandnew1', 'password_confirmation' => 'brandnew1'];
});

it('resets the password with a code, once', function (): void {
    $this->postJson('/api/v1/auth/password/forgot', ['login' => '01712345421'])->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertOk()->assertExactJson(['data' => ['next' => 'reset_password']]);
    $this->assertGuest('web');

    $this->postJson('/api/v1/auth/password/reset', $this->new)->assertNoContent();
    $this->postJson('/api/v1/auth/password/reset', $this->new)->assertJsonPath('code', 'reset_expired');

    $this->postJson('/api/v1/auth/login', ['login' => '01712345421', 'password' => 'password1'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['login' => '01712345421', 'password' => 'brandnew1'])->assertOk();
});

it('refuses a reset without a confirmed code or after ten minutes', function (): void {
    $this->postJson('/api/v1/auth/password/reset', $this->new)->assertJsonPath('code', 'reset_expired');

    $this->postJson('/api/v1/auth/password/forgot', ['login' => '01712345421']);
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])->assertOk();
    $this->travel(11)->minutes();
    $this->postJson('/api/v1/auth/password/reset', $this->new)->assertJsonPath('code', 'reset_expired');
});

it('logs out other devices when the password changes', function (): void {
    $this->postJson('/api/v1/auth/login', ['login' => '01712345421', 'password' => 'password1'])->assertOk();
    $this->getJson('/api/v1/auth/me')->assertOk();

    // The change happens on another device.
    $this->user->fresh()->update(['password' => 'brandnew1']);
    Auth::forgetGuards();

    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});
