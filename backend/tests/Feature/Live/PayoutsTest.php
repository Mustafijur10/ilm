<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\Payouts;
use App\Domain\Payments\Refunds;
use App\Models\Classroom;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\PayoutBatch;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;

/** A new student pays one month of ৳1,500 in test mode. */
function payMonth(Classroom $classroom): Order
{
    test()->actingAs(person(Role::Student));
    $path = test()->postJson("/api/v1/classrooms/{$classroom->slug}/join", ['student_name' => 'Rafi Hasan', 'trial' => false, 'terms' => true])->assertOk()->json('data.path');
    test()->postJson('/api/v1/orders/'.basename($path).'/pay', ['method' => 'bkash', 'agree' => true])->assertOk();
    test()->get('/api/v1/payments/'.Payment::latest('id')->first()->key.'/return?result=paid')->assertStatus(303);

    return Order::firstWhere('reference', basename($path));
}

function payoutAccount(User $user, string $number = '01712345678'): PayoutAccount
{
    return PayoutAccount::create(['user_id' => $user->id, 'method' => 'bkash', 'name' => $user->name, 'number' => $number]);
}

test('the 90 percent of a teacher arrives with the next payout', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 12:00', 'Asia/Dhaka'));
    [$first, $second] = Classroom::factory()->count(2)->create();
    [$teacher, $other] = [$first->tutorProfile->user, $second->tutorProfile->user];
    payMonth($first);
    payMonth($first);
    payMonth($second);
    payoutAccount($teacher);

    $this->actingAs($teacher)->getJson('/api/v1/earnings')->assertOk()->assertJsonPath('data.waiting_minor', 270000)
        ->assertJsonPath('data.months.0', ['month' => '2027-03', 'net_minor' => 270000, 'fee_minor' => 30000])
        ->assertJsonPath('data.account.number', '••••••••678');

    $payouts = app(Payouts::class);
    $payouts->runDay(CarbonImmutable::parse('2027-04-01'));
    $payouts->runDay(CarbonImmutable::parse('2027-04-02'));
    $batch = PayoutBatch::firstWhere('day', '2027-04-01');
    expect(PayoutBatch::where('day', '>=', '2027-04-01')->count())->toBe(1)->and($batch->payouts)->toHaveCount(2);

    // The other teacher has no account yet and has to wait.
    $this->actingAs(person(Role::Finance));
    $this->getJson('/api/v1/admin/payouts')->assertOk()->assertJsonPath('data.payouts.0.amount_minor', 270000)->assertJsonPath('data.payouts.1.method', null);
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertNoContent();
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertStatus(409)->assertJsonPath('code', 'no_payouts_ready');
    expect($this->get("/api/v1/admin/payout-batches/{$batch->id}/file")->assertOk()->streamedContent())->toContain('01712345678', '2700.00')->not->toContain($other->name);

    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/sent")->assertNoContent();
    $this->postJson('/api/v1/admin/payouts/'.$batch->payouts()->firstWhere('user_id', $teacher->id)->id.'/sent')->assertStatus(409);
    $ledger = app(Ledger::class);
    expect($ledger->balance(Account::TeacherShare, userId: $teacher->id))->toBe(0)
        ->and($ledger->balance(Account::TeacherShare, userId: $other->id))->toBe(-135000)
        ->and($ledger->balance(Account::Bkash))->toBeGreaterThan(0)
        ->and(UserNotification::where('user_id', $teacher->id)->where('event', 'payout_sent')->exists())->toBeTrue();

    payoutAccount($other);
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertNoContent();
    // Money that is on its way is not paid twice.
    expect($payouts->prepare(CarbonImmutable::parse('2027-05-01'))->payouts()->count())->toBe(0);
});

test('refunds lower a payout', function (): void {
    $classroom = Classroom::factory()->create();
    $teacher = $classroom->tutorProfile->user;
    payoutAccount($teacher);
    $order = payMonth($classroom);
    payMonth($classroom);
    $refund = app(Refunds::class)->request($order, 'changed_mind', null);
    $batch = app(Payouts::class)->prepare(CarbonImmutable::parse('2027-04-01'));
    expect($batch->payouts()->sole()->amount_minor)->toBe(135000);

    $again = Order::where('id', '!=', $order->id)->latest('id')->first();
    $second = app(Refunds::class)->request($again, 'changed_mind', null);
    $this->actingAs(person(Role::Finance));
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertStatus(409);
    app(Refunds::class)->approve($refund);
    app(Refunds::class)->approve($second, 50000);
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertNoContent();
    expect($batch->payouts()->sole()->amount_minor)->toBe(90000);
});

test('staff can hold a payout and only finance sees payouts', function (): void {
    $classroom = Classroom::factory()->create();
    payoutAccount($classroom->tutorProfile->user);
    payMonth($classroom);
    $batch = app(Payouts::class)->prepare(CarbonImmutable::parse('2027-04-01'));
    $payout = Payout::sole();

    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/payouts')->assertForbidden();
    $this->actingAs(person(Role::Finance));
    $this->postJson("/api/v1/admin/payouts/{$payout->id}/hold", ['reason' => 'Open report'])->assertNoContent();
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertStatus(409);
    $this->postJson("/api/v1/admin/payouts/{$payout->id}/release")->assertNoContent();
    $this->postJson("/api/v1/admin/payout-batches/{$batch->id}/approve")->assertNoContent();
});

test('changing the payout account needs the password', function (): void {
    $teacher = Classroom::factory()->create()->tutorProfile->user;
    $this->actingAs($teacher);
    $data = ['method' => 'bank', 'name' => 'Nusrat Jahan', 'number' => '1234567890123', 'bank_name' => 'Dutch-Bangla Bank', 'routing' => '090261234', 'password' => 'wrong'];
    $this->putJson('/api/v1/payout-account', $data)->assertJsonValidationErrors('password');
    $this->putJson('/api/v1/payout-account', [...$data, 'password' => 'password1', 'routing' => null])->assertJsonValidationErrors('routing');
    $this->putJson('/api/v1/payout-account', [...$data, 'password' => 'password1'])->assertNoContent();
    $account = PayoutAccount::sole();
    expect($account->number)->toBe('1234567890123')->and($account->getRawOriginal('number'))->not->toContain('1234567890123');
    $this->actingAs(person(Role::Student))->getJson('/api/v1/earnings')->assertForbidden();
});
