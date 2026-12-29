<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Settings\Settings;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\User;

beforeEach(function (): void {
    $this->sms = fakeSms();
});

it('creates the account only after the code is confirmed', function (): void {
    $this->postJson('/api/v1/auth/register', registration())
        ->assertOk()->assertJsonPath('data.next', 'verify');

    expect(User::count())->toBe(0)
        ->and($this->sms->messages[0]['to'])->toBe('+8801712345421');

    $this->getJson('/api/v1/auth/otp')->assertJsonPath('data.challenge.sent_to', '+880 17•• ••• 421');

    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertOk()
        ->assertJsonPath('data.user.status', 'pending_review')
        ->assertJsonPath('data.user.role', 'guardian');

    $user = User::sole();
    expect($user->phone_verified_at)->not->toBeNull()
        ->and($user->role())->toBe(Role::Guardian)
        ->and(password_verify('secret123', $user->password))->toBeTrue()
        ->and(AuditLog::where('action', 'account.registered')->count())->toBe(1);
    $this->assertAuthenticatedAs($user, 'web');
});

it('lets new accounts in but not to business data', function (): void {
    $this->actingAs(User::factory()->pending()->withRole(Role::Guardian)->create());

    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->getJson('/api/v1/admin/approvals')->assertForbidden()->assertJsonPath('code', 'account_not_active');
});

it('does not reveal that a number already has an account until it is confirmed', function (): void {
    person(Role::Guardian, ['phone' => '+8801712345421']);

    $this->postJson('/api/v1/auth/register', registration())->assertOk()->assertJsonPath('data.next', 'verify');
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertConflict()->assertJsonPath('code', 'already_registered');

    expect(User::count())->toBe(1);
    $this->assertGuest('web');
});

it('checks the form', function (array $changes, string $field): void {
    $this->postJson('/api/v1/auth/register', registration($changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($this->sms->messages)->toBeEmpty();
})->with([
    'staff role' => [['role' => 'super_admin'], 'role'],
    'student role' => [['role' => 'student'], 'role'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'foreign phone for a guardian' => [['phone' => '+447911123456'], 'phone'],
    'short password' => [['password' => 'abc1', 'password_confirmation' => 'abc1'], 'password'],
    'password without a number' => [['password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh'], 'password'],
    'different passwords' => [['password_confirmation' => 'other1234'], 'password'],
    'no area' => [['area_id' => null], 'area_id'],
    'unknown area' => [['area_id' => 999999], 'area_id'],
    'tutor without gender' => [['role' => 'tutor'], 'gender'],
    'terms not accepted' => [['terms' => false], 'terms'],
]);

it('accepts a family with a foreign number and no area', function (): void {
    $this->postJson('/api/v1/auth/register', registration([
        'role' => 'family', 'phone' => '+44 7911 123456', 'abroad' => true, 'area_id' => null, 'email' => '',
    ]))->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])->assertOk();

    expect(User::sole()->phone)->toBe('+447911123456')->and(User::sole()->email)->toBeNull();
});

it('refuses a whole city as an area', function (): void {
    $this->postJson('/api/v1/auth/register', registration(['area_id' => areaId('dhaka')]))
        ->assertJsonValidationErrors('area_id');
});

it('follows the approval rules from settings', function (): void {
    $settings = app(Settings::class);
    $register = function (string $phone): User {
        $this->flushSession();
        $this->postJson('/api/v1/auth/register', registration(['phone' => $phone, 'email' => null]))->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])->assertOk();
        $this->postJson('/api/v1/auth/logout');

        return User::firstWhere('phone', "+88{$phone}");
    };

    $settings->update('registration', ['auto_approve_guardian' => true]);
    expect($register('01712345001')->status)->toBe(AccountStatus::PendingReview);

    Area::whereKey(areaId('mirpur-10'))->update(['is_live' => true]);
    expect($register('01712345002')->status)->toBe(AccountStatus::Active);

    $settings->update('registration', ['auto_approve_guardian' => false, 'approve_guardian' => false]);
    expect($register('01712345003')->status)->toBe(AccountStatus::Active);

    $settings->update('registration', ['require_email' => true]);
    $this->postJson('/api/v1/auth/register', registration(['email' => null]))->assertJsonValidationErrors('email');
});

it('writes messages in the chosen language', function (): void {
    $this->withHeader('Accept-Language', 'bn');

    $this->postJson('/api/v1/auth/register', registration(['phone' => '1']))
        ->assertJsonPath('errors.phone.0', 'সঠিক মোবাইল নম্বর লিখুন, যেমন 01712345678।');
    $this->postJson('/api/v1/auth/register', registration())->assertOk();

    expect($this->sms->messages[0]['message'])->toContain('আপনার কোড');
});

it('answers only our own website', function (): void {
    $this->withHeader('Origin', 'https://other.example')
        ->postJson('/api/v1/auth/register', registration())
        ->assertBadRequest()->assertJsonPath('code', 'website_only');
});
