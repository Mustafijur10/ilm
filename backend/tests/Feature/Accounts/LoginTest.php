<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\TemporaryPassword;
use App\Models\AuditLog;

beforeEach(function (): void {
    $this->sms = fakeSms();
});

function logIn(string $login, string $password, bool $remember = false)
{
    return test()->postJson('/api/v1/auth/login', compact('login', 'password', 'remember'));
}

it('logs in with a phone number or email', function (string $login): void {
    $user = person(Role::Tutor, ['phone' => '+8801712345421', 'email' => 'tutor@example.com']);

    logIn($login, 'password1')->assertOk()->assertJsonPath('data.user.id', $user->id)
        ->assertJsonMissingPath('data.user.password');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.role', 'tutor');
})->with(['01712345421', '০১৭১২৩৪৫৪২১', 'Tutor@Example.com']);

it('logs out', function (): void {
    person(Role::Tutor, ['phone' => '+8801712345421']);
    logIn('01712345421', 'password1')->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->assertGuest('web');
});

it('answers 401 without a login', function (): void {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    $this->get('/api/v1/auth/me')->assertUnauthorized();
});

it('locks password login for 15 minutes after five wrong tries', function (string $login, bool $exists): void {
    if ($exists) {
        person(Role::Tutor, ['phone' => '+8801712345421']);
    }

    foreach (range(1, 5) as $ignored) {
        logIn($login, 'wrong-password')->assertUnprocessable()->assertJsonPath('code', 'invalid_credentials');
    }
    logIn($login, 'password1')->assertTooManyRequests()->assertJsonPath('code', 'login_locked');

    expect(AuditLog::where('action', 'login.locked')->count())->toBe(1);
    $this->travel(16)->minutes();
    logIn($login, 'password1')->assertStatus($exists ? 200 : 422);
})->with([['01712345421', true], ['01799999999', false]]);

it('keeps suspended accounts out', function (): void {
    person(Role::Tutor, ['phone' => '+8801712345421', 'status' => AccountStatus::Suspended]);

    logIn('01712345421', 'password1')->assertForbidden()->assertJsonPath('code', 'account_suspended');
    $this->assertGuest('web');
});

it('asks staff for a code as well as the password', function (): void {
    $admin = person(Role::SuperAdmin, ['phone' => '+8801812345678']);

    logIn('01812345678', 'password1', remember: true)->assertOk()->assertExactJson(['data' => ['next' => 'verify']]);
    $this->assertGuest('web');

    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertOk()->assertJsonPath('data.user.staff', true);
    $this->assertAuthenticatedAs($admin, 'web');
});

it('cancels a staff code when the password changes in between', function (): void {
    $admin = person(Role::SuperAdmin, ['phone' => '+8801812345678']);
    logIn('01812345678', 'password1');
    $admin->update(['password' => 'changed123']);

    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertJsonPath('code', 'code_expired');
    $this->assertGuest('web');
});

it('accepts a temporary password once and then asks for a new one', function (): void {
    $user = person(Role::Student, ['phone' => '+8801712345421']);
    $password = app(TemporaryPassword::class)->issue($user);
    expect($password)->toMatch('/^[A-Za-z2-9]{8}$/');

    logIn('01712345421', $password)->assertOk()->assertJsonPath('data.user.must_change_password', true);
    $this->postJson('/api/v1/auth/password/first', ['password' => 'mine1234', 'password_confirmation' => 'mine1234'])
        ->assertOk()->assertJsonPath('data.must_change_password', false);
    // Still logged in after the change.
    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->postJson('/api/v1/auth/password/first', ['password' => 'mine1234', 'password_confirmation' => 'mine1234'])
        ->assertConflict();

    $this->postJson('/api/v1/auth/logout');
    logIn('01712345421', $password)->assertJsonPath('code', 'invalid_credentials');
    logIn('01712345421', 'mine1234')->assertOk();
});

it('refuses a temporary password that was already used', function (): void {
    $user = person(Role::Student, ['phone' => '+8801712345421']);
    $password = app(TemporaryPassword::class)->issue($user);

    logIn('01712345421', $password)->assertOk();
    $this->postJson('/api/v1/auth/logout');
    logIn('01712345421', $password)->assertJsonPath('code', 'invalid_credentials');
});

it('refuses a temporary password after 24 hours', function (): void {
    $user = person(Role::Student, ['phone' => '+8801712345421']);
    $password = app(TemporaryPassword::class)->issue($user);
    $this->travel(25)->hours();

    logIn('01712345421', $password)->assertJsonPath('code', 'temporary_password_expired');
});

it('keeps people with a temporary password away from business data', function (): void {
    $this->actingAs(person(Role::SuperAdmin, ['must_change_password' => true]));

    $this->getJson('/api/v1/admin/approvals')->assertForbidden()->assertJsonPath('code', 'password_change_required');
});

it('creates the first admin from the command line', function (): void {
    $this->artisan('ilm:create-admin', ['phone' => '01812345678', 'name' => 'Owner'])->assertSuccessful();
    $this->artisan('ilm:create-admin', ['phone' => '123', 'name' => 'Owner'])->assertFailed();

    person(Role::Guardian, ['phone' => '+8801712345421']);
    $this->artisan('ilm:create-admin', ['phone' => '01712345421', 'name' => 'X'])->assertFailed();
});
