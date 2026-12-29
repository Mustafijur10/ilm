<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\AssistedMatching;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\WatchPayments;
use App\Integrations\Payments\GatewayError;
use App\Integrations\Payments\PaymentGateway;
use App\Integrations\Payments\PaymentResult;
use App\Integrations\Payments\StartedPayment;
use App\Integrations\Payments\TestGateway;
use App\Models\Coupon;
use App\Models\Credit;
use App\Models\LedgerEntry;
use App\Models\MatchingOrder;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Requirement;
use App\Models\Settlement;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A gateway that answers whatever the test wants. */
final class FakeGateway implements PaymentGateway
{
    public PaymentResult $result;

    public bool $refuses = false;

    public ?string $refund = 'RF1';

    public function start(Payment $payment, string $returnUrl): StartedPayment
    {
        return $this->refuses ? throw new GatewayError('down') : new StartedPayment('https://pay.example/'.$payment->id, "S{$payment->id}");
    }

    public function check(Payment $payment, array $callback = []): PaymentResult
    {
        return $this->result ?? PaymentResult::paid("TX{$payment->id}", $payment->amount_minor, $payment->currency);
    }

    public function refund(Payment $payment, Refund $refund): ?string
    {
        return $this->refund;
    }
}

/** Buys the package and returns the order's reference. */
function buy(Requirement $requirement, string $package = 'matching-plus'): string
{
    test()->actingAs($requirement->guardian);

    return test()->postJson("/api/v1/guardian/requirements/{$requirement->id}/matching", ['package' => $package])
        ->assertCreated()->json('data.order');
}

function payWith(string $order, string $method = 'bkash', array $more = []): Payment
{
    test()->postJson("/api/v1/orders/{$order}/pay", ['method' => $method, 'agree' => true, ...$more])->assertOk();

    return Payment::latest('id')->first();
}

function comeBack(Payment $payment): void
{
    test()->get("/api/v1/payments/{$payment->key}/return")->assertStatus(303);
}

function balance(Account $account): int
{
    return app(Ledger::class)->balance($account);
}

beforeEach(function (): void {
    fakeSms();
    $this->gateway = new FakeGateway;
    app()->instance(TestGateway::class, $this->gateway);
    $this->requirement = Requirement::factory()->forSubjects('Physics')
        ->create(['guardian_id' => person(Role::Guardian, ['name' => 'Rafiq Ahmed'])->id]);
});

afterEach(function (): void {
    // Whatever happened, no money appeared or disappeared.
    expect((int) LedgerEntry::sum('amount_minor'))->toBe(0);
});

it('takes a payment, books it once and starts the 48 hours', function (): void {
    $this->freezeSecond();
    $order = buy($this->requirement);
    $this->getJson("/api/v1/orders/{$order}")->assertJsonPath('data.total_minor', 49900)
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.methods', ['bkash', 'nagad', 'card', 'bank']);
    $payment = payWith($order);
    comeBack($payment);
    // Gateways repeat themselves.
    comeBack($payment);

    $this->getJson("/api/v1/orders/{$order}")->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.payment.gateway_transaction', "TX{$payment->id}")
        ->assertJsonPath('data.next', "/guardian/requirements/{$this->requirement->id}");
    // 1.5% of 499 taka is the gateway's fee.
    expect(balance(Account::Bkash))->toBe(49900 - 749)->and(balance(Account::GatewayFees))->toBe(749)
        ->and(balance(Account::MatchingIncome))->toBe(-49900)
        ->and(MatchingOrder::sole()->due_at->equalTo(now()->addHours(48)))->toBeTrue()
        ->and(UserNotification::where('event', 'payment_received')->count())->toBe(1);
});

it('keeps failed and unclear payments apart from paid ones', function (PaymentResult $result, string $status): void {
    $this->gateway->result = $result;
    $payment = payWith($order = buy($this->requirement));
    comeBack($payment);

    $this->getJson("/api/v1/orders/{$order}")->assertJsonPath('data.status', 'pending')->assertJsonPath('data.payment.status', $status);
    expect(LedgerEntry::count())->toBe(0);
})->with([
    'declined' => [fn () => PaymentResult::failed('declined'), 'failed'],
    'still open' => [fn () => PaymentResult::pending(), 'started'],
    'less money' => [fn () => PaymentResult::paid('TX', 100, 'BDT'), 'failed'],
    'another currency' => [fn () => PaymentResult::paid('TX', 49900, 'USD'), 'failed'],
]);

it('finds payments of people who closed the browser', function (): void {
    $payment = payWith($order = buy($this->requirement));
    $this->travel(11)->minutes();
    app(WatchPayments::class)->finishOpen();
    expect($payment->fresh()->status->value)->toBe('paid')->and(Order::firstWhere('reference', $order)->status->value)->toBe('paid');
});

it('lets orders expire, but still accepts money that arrives late', function (): void {
    $this->gateway->result = PaymentResult::pending();
    $payment = payWith($order = buy($this->requirement));
    $this->travel(3)->days();
    app(WatchPayments::class)->finishOpen();
    app(WatchPayments::class)->finishOpen();
    expect($payment->fresh()->status->value)->toBe('expired')->and(Order::sole()->status->value)->toBe('expired');
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bkash', 'agree' => true])->assertConflict();

    $this->gateway->result = PaymentResult::paid('LATE', 49900, 'BDT');
    comeBack($payment);
    expect(Order::sole()->status->value)->toBe('paid');
});

it('sends money back that was paid twice or too late', function (): void {
    $order = buy($this->requirement);
    [$first, $second] = [payWith($order), payWith($order, 'nagad')];
    comeBack($first);
    comeBack($second);

    expect(Order::sole()->status->value)->toBe('paid')->and(Refund::sole())
        ->payment_id->toBe($second->id)->status->value->toBe('sent')
        ->and(balance(Account::ToReturn))->toBe(0)->and(balance(Account::MatchingIncome))->toBe(-49900);
});

it('returns money when the requirement closed before it arrived', function (): void {
    $payment = payWith(buy($this->requirement));
    $this->requirement->update(['status' => 'closed']);
    comeBack($payment);

    expect(Refund::sole()->reason)->toBe('paid_twice')->and(balance(Account::MatchingIncome))->toBe(0);
});

it('says so when a gateway is down', function (): void {
    $this->gateway->refuses = true;
    $order = buy($this->requirement);
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bkash', 'agree' => true])
        ->assertServiceUnavailable()->assertJsonPath('code', 'gateway_unavailable');
});

it('checks bank transfers by hand', function (): void {
    Storage::fake('local');
    $order = buy($this->requirement);
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bank', 'agree' => true])->assertJsonValidationErrorFor('bank_reference');
    $payment = payWith($order, 'bank', ['bank_reference' => 'FT2611', 'slip' => UploadedFile::fake()->image('slip.jpg')]);
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bank', 'agree' => true, 'bank_reference' => 'FT2611'])
        ->assertConflict()->assertJsonPath('code', 'already_checking');

    $this->actingAs(person(Role::Finance));
    $this->getJson('/api/v1/admin/payments/checking')->assertJsonPath('data.0.order', $order)->assertJsonPath('data.0.has_slip', true);
    $this->get("/api/v1/admin/payments/{$payment->key}/slip")->assertOk();
    $this->postJson("/api/v1/admin/payments/{$payment->key}/decision", ['received' => true])->assertNoContent();
    $this->postJson("/api/v1/admin/payments/{$payment->key}/decision", ['received' => false])->assertConflict();
    expect(Order::sole()->status->value)->toBe('paid')->and(balance(Account::Bank))->toBe(49900);
});

it('lets the payer try again when a transfer was not found', function (): void {
    $payment = payWith($order = buy($this->requirement), 'bank', ['bank_reference' => 'WRONG']);
    $this->actingAs(person(Role::Finance))
        ->postJson("/api/v1/admin/payments/{$payment->key}/decision", ['received' => false])->assertNoContent();
    $this->actingAs($this->requirement->guardian);
    comeBack(payWith($order));
    expect(Order::sole()->status->value)->toBe('paid');
});

it('takes cash at the office', function (): void {
    $order = buy($this->requirement);
    $this->actingAs(person(Role::Finance))->postJson("/api/v1/admin/orders/{$order}/cash")->assertNoContent();
    $this->postJson("/api/v1/admin/orders/{$order}/cash")->assertConflict();
    expect(balance(Account::Cash))->toBe(49900);
});

it('uses coupons and credit, and gives credit back after a refund', function (): void {
    $guardian = $this->requirement->guardian;
    Credit::create(['user_id' => $guardian->id, 'amount_minor' => 20000, 'reason' => 'referral']);
    Coupon::create(['code' => 'START10', 'percent' => 10, 'max_uses' => 1]);
    $order = buy($this->requirement);
    $this->postJson("/api/v1/orders/{$order}/coupon", ['code' => 'NOPE'])->assertConflict()->assertJsonPath('code', 'coupon_invalid');
    $this->postJson("/api/v1/orders/{$order}/coupon", ['code' => ' start10 '])->assertNoContent();
    $this->getJson("/api/v1/orders/{$order}")->assertJsonPath('data.discount_minor', 4990)
        ->assertJsonPath('data.credit_minor', 20000)->assertJsonPath('data.total_minor', 24910);
    comeBack(payWith($order));
    expect(Credit::balanceOf($guardian))->toBe(0)->and(Coupon::sole()->used)->toBe(1);

    $this->postJson("/api/v1/orders/{$order}/refund", ['reason' => 'by_mistake'])->assertNoContent();
    $this->postJson("/api/v1/orders/{$order}/refund", ['reason' => 'by_mistake'])->assertConflict();
    $this->actingAs(person(Role::Finance))
        ->postJson('/api/v1/admin/refunds/'.Refund::sole()->id.'/decision', ['approve' => true])->assertNoContent();

    expect(Credit::balanceOf($guardian))->toBe(20000)->and(Order::sole()->status->value)->toBe('refunded')
        ->and(Refund::sole()->status->value)->toBe('sent')->and(balance(Account::MatchingIncome))->toBe(0)
        ->and(MatchingOrder::sole()->status)->toBe('cancelled');
});

it('needs no gateway when credit covers everything', function (): void {
    Credit::create(['user_id' => $this->requirement->guardian_id, 'amount_minor' => 60000, 'reason' => 'referral']);
    $order = buy($this->requirement);
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bkash', 'agree' => true])->assertOk();
    expect(Order::sole()->status->value)->toBe('paid')->and(Payment::count())->toBe(0)
        ->and(Credit::balanceOf($this->requirement->guardian))->toBe(10100);
    $this->travel(49)->hours();
    app(AssistedMatching::class)->refundLate();
    expect(Order::sole()->status->value)->toBe('refunded')->and(Credit::balanceOf($this->requirement->guardian))->toBe(60000);
});

it('refunds a part, never more than was paid, and declines with a reason', function (): void {
    comeBack(payWith($order = buy($this->requirement)));
    $this->postJson("/api/v1/orders/{$order}/refund", ['reason' => 'not_happy'])->assertNoContent();
    $this->actingAs(person(Role::Finance));
    $url = '/api/v1/admin/refunds/'.Refund::sole()->id.'/decision';
    $this->postJson($url, ['approve' => true, 'amount_minor' => 50000])->assertConflict()->assertJsonPath('code', 'refund_too_much');
    $this->postJson($url, ['approve' => false])->assertJsonValidationErrorFor('answer');
    $this->postJson($url, ['approve' => true, 'amount_minor' => 10000])->assertNoContent();
    expect(Order::sole())->status->value->toBe('paid')->refunded_minor->toBe(10000)
        ->and(balance(Account::MatchingIncome))->toBe(-39900);

    $this->postJson("/api/v1/admin/orders/{$order}/refund", ['note' => 'Called us'])->assertNoContent();
    expect(Refund::latest('id')->first()->amount_minor)->toBe(39900);
    $this->postJson('/api/v1/admin/refunds/'.Refund::latest('id')->first()->id.'/decision', ['approve' => false, 'answer' => 'Delivered.'])->assertNoContent();
    $this->actingAs($this->requirement->guardian)->getJson("/api/v1/orders/{$order}")->assertJsonPath('data.refund.answer', 'Delivered.');
});

it('leaves refunds to staff when the gateway cannot send them', function (): void {
    $this->gateway->refund = null;
    comeBack(payWith($order = buy($this->requirement), 'nagad'));
    $this->postJson("/api/v1/orders/{$order}/refund", ['reason' => 'other'])->assertNoContent();
    $refund = Refund::sole();
    $this->actingAs(person(Role::Finance));
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/decision", ['approve' => true])->assertNoContent();
    expect($refund->fresh()->status->value)->toBe('approved');
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/sent", ['reference' => 'NG77'])->assertNoContent();
    expect($refund->fresh()->status->value)->toBe('sent');
});

it('refunds assisted matching by itself after 48 hours without three tutors', function (int $tutors, string $status): void {
    comeBack(payWith(buy($this->requirement)));
    $ids = TutorProfile::factory()->count($tutors)->sequence(fn () => [])->teaching('Physics', 6000)->in('mirpur-10')->create()->modelKeys();
    $this->actingAs(person(Role::Operations));
    $this->postJson("/api/v1/admin/requirements/{$this->requirement->id}/suggestions", ['tutor_ids' => $ids])->assertNoContent();
    $this->travel(49)->hours();
    app(AssistedMatching::class)->refundLate();
    app(AssistedMatching::class)->refundLate();

    expect(Order::sole()->status->value)->toBe($status);
})->with(['two tutors' => [2, 'refunded'], 'three tutors' => [3, 'paid']]);

it('sells one package per requirement and replaces an unpaid choice', function (): void {
    $basic = buy($this->requirement, 'matching-basic');
    $plus = buy($this->requirement);
    $this->postJson("/api/v1/orders/{$basic}/pay", ['method' => 'bkash', 'agree' => true])->assertConflict();
    comeBack(payWith($plus));
    $this->postJson("/api/v1/guardian/requirements/{$this->requirement->id}/matching", ['package' => 'matching-basic'])
        ->assertConflict()->assertJsonPath('code', 'matching_bought');
});

it('compares each day with the gateways', function (): void {
    comeBack(payWith($order = buy($this->requirement)));
    $today = CarbonImmutable::now();
    app(WatchPayments::class)->match($today);
    expect(Settlement::sole())->payments->toBe(1)->mismatches->toBe(0);
    $this->gateway->result = PaymentResult::pending();
    app(WatchPayments::class)->match($today);
    expect(Settlement::sole())->mismatches->toBe(1)->to_check->toBe([$order]);
});

it('keeps orders and the payments page private', function (): void {
    $order = buy($this->requirement);
    $this->actingAs(person(Role::Guardian))->getJson("/api/v1/orders/{$order}")->assertNotFound();
    $this->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bkash', 'agree' => true])->assertNotFound();
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/payments')->assertForbidden();
});

it('shows staff the payments and exports them', function (): void {
    User::whereKey($this->requirement->guardian_id)->update(['name' => '=1+1']);
    comeBack(payWith(buy($this->requirement->refresh())));
    $this->actingAs(person(Role::Finance));
    $this->getJson('/api/v1/admin/payments')->assertOk()->assertJsonPath('stats.today_minor', 49900)
        ->assertJsonPath('stats.success_percent', 100)->assertJsonPath('data.0.payer_role', 'guardian');
    $this->getJson('/api/v1/admin/payments?status=failed')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/gateways')->assertJsonPath('data.0.amount_minor', 49900)->assertJsonPath('data.0.test', true);
    $this->getJson('/api/v1/admin/refunds')->assertOk();
    // A name must not run as a formula in Excel.
    expect($this->get('/api/v1/admin/payments/export')->assertOk()->streamedContent())->toContain("'=1+1")->toContain('499.00');
});

it('manages coupons', function (): void {
    $this->actingAs(person(Role::Finance));
    $this->postJson('/api/v1/admin/coupons', ['code' => 'eid-20', 'percent' => 20])->assertCreated();
    $this->postJson('/api/v1/admin/coupons', ['code' => 'EID-20', 'percent' => 20])->assertJsonValidationErrorFor('code');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'BOTH', 'percent' => 20, 'amount_minor' => 500])->assertUnprocessable();
    $this->patchJson('/api/v1/admin/coupons/'.Coupon::sole()->id, ['is_active' => false])->assertNoContent();
    expect(Coupon::sole()->isUsable())->toBeFalse();
});
