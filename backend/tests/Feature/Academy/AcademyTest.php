<?php

use App\Domain\Academy\Subscriptions;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Models\AcademyCourse;
use App\Models\AcademyPlan;
use App\Models\AcademySession;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\AcademySeeder;

beforeEach(function (): void {
    $this->seed(AcademySeeder::class);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00', 'UTC'));
});

/** Accounts made by staff have their own password, which the last person's session does not fit. */
function academyUser(User $user): void
{
    test()->flushSession();
    test()->actingAs($user);
}

/** @return array<string, mixed> */
function trialForm(array $changes = []): array
{
    return [
        'name' => 'Nazmul Huda', 'phone' => '+971 50 123 4567', 'country' => 'AE', 'timezone' => 'Asia/Dubai',
        'academy_course_id' => AcademyCourse::value('id'), 'student_age' => 8, 'teacher_gender' => 'female', ...$changes,
    ];
}

/** @return array<string, mixed> */
function enrolment(TutorProfile $tutor, array $changes = []): array
{
    return [
        'name' => 'Nazmul Huda', 'phone' => '+971501234567', 'locale' => 'en', 'student_name' => 'Zayan', 'student_age' => 8,
        'country' => 'AE', 'timezone' => 'Asia/Dubai', 'academy_course_id' => AcademyCourse::value('id'),
        'academy_plan_id' => AcademyPlan::firstWhere('classes', 8)->id, 'currency' => 'USD', 'tutor_profile_id' => $tutor->id,
        'meeting_link' => 'https://meet.google.com/abc-defg-hij', 'times' => [['weekday' => 1, 'starts_at' => '18:00'], ['weekday' => 4, 'starts_at' => '18:00']], ...$changes,
    ];
}

function payAcademy(AcademySubscription $subscription): Order
{
    academyUser($subscription->user);
    $order = Order::firstWhere('reference', test()->postJson("/api/v1/family/students/{$subscription->id}/pay")->assertOk()->json('data.order'));
    test()->postJson("/api/v1/orders/{$order->reference}/pay", ['method' => 'card', 'agree' => true])->assertOk();
    test()->get('/api/v1/payments/'.Payment::latest('id')->first()->key.'/return?result=paid')->assertStatus(303);

    return $order->refresh();
}

/** A student with a paid month. */
function academyStudent(array $changes = []): AcademySubscription
{
    academyUser(person(Role::Operations));
    $id = test()->postJson('/api/v1/admin/academy/students', enrolment(TutorProfile::factory()->create(['level' => 3]), $changes))->assertCreated()->json('data.id');
    $subscription = AcademySubscription::findOrFail($id);
    $subscription->user->forceFill(['must_change_password' => false])->save();
    payAcademy($subscription);

    return $subscription->refresh();
}

test('a family in Dubai books a trial, subscribes and sees its own time', function (): void {
    $this->getJson('/api/v1/academy')->assertOk()->assertJsonCount(6, 'data.courses')->assertJsonPath('data.plans.1.prices.USD', 4000);
    $this->postJson('/api/v1/academy/trials', trialForm(['timezone' => 'Europe/London']))->assertJsonValidationErrors('timezone');
    $this->postJson('/api/v1/academy/trials', trialForm())->assertCreated();
    $this->postJson('/api/v1/academy/trials', trialForm())->assertStatus(409)->assertJsonPath('code', 'trial_requested');
    $trial = AcademyTrial::sole();
    $tutor = TutorProfile::factory()->create(['level' => 3]);

    academyUser(person(Role::Operations));
    $link = 'https://us02web.zoom.us/j/123';
    $this->postJson("/api/v1/admin/academy/trials/{$trial->id}/schedule", ['tutor_profile_id' => $tutor->id, 'starts' => '2027-03-12T20:00', 'meeting_link' => 'https://evil.test/zoom.us/'])->assertJsonValidationErrors('meeting_link');
    $this->postJson("/api/v1/admin/academy/trials/{$trial->id}/schedule", ['tutor_profile_id' => $tutor->id, 'starts' => '2027-03-12T20:00', 'meeting_link' => $link])->assertNoContent();
    // 8 PM in Dhaka is 6 PM in Dubai.
    expect(MessageLog::where('recipient', '+971501234567')->sole()->data)->toMatchArray(['timezone' => 'Asia/Dubai', 'starts_at' => '2027-03-12T14:00:00+00:00']);

    $this->postJson("/api/v1/admin/academy/trials/{$trial->id}/finish", ['status' => 'done'])->assertNoContent();
    $this->postJson('/api/v1/admin/academy/students', enrolment($tutor, ['academy_trial_id' => $trial->id]))->assertCreated();
    $subscription = AcademySubscription::sole();
    expect($trial->refresh()->status)->toBe('enrolled')->and($subscription->user->role())->toBe(Role::Family)
        ->and($subscription->user->must_change_password)->toBeTrue()->and($subscription->sessions()->count())->toBe(0);

    $subscription->user->forceFill(['must_change_password' => false])->save();
    $order = payAcademy($subscription);
    expect($order)->currency->toBe('USD')->total_minor->toBe(3000);
    $first = $this->getJson('/api/v1/family/academy')->assertOk()->assertJsonPath('data.students.0.left', 8)->assertJsonCount(8, 'data.students.0.next')->json('data.students.0.next.0.starts_at');
    // The next Thursday at 18:00 in Dubai.
    expect(CarbonImmutable::parse($first)->setTimezone('Asia/Dubai')->format('D H:i'))->toBe('Thu 18:00');
});

test('classes keep the time of the family when clocks change', function (): void {
    $subscription = academyStudent(['country' => 'GB', 'timezone' => 'Europe/London', 'currency' => 'GBP', 'phone' => '+447911123456']);
    $times = $subscription->sessions()->orderBy('starts_at')->get();
    // The clocks in London change on 28 March 2027.
    expect($times->map(fn (AcademySession $session): string => $session->starts_at->setTimezone('Europe/London')->format('H:i'))->unique()->all())->toBe(['18:00'])
        ->and($times->map(fn (AcademySession $session): string => $session->starts_at->format('H:i'))->unique()->values()->all())->toBe(['18:00', '17:00']);
});

test('money is earned class by class and split 75 to 25', function (): void {
    $subscription = academyStudent();
    $ledger = app(Ledger::class);
    $teacher = $subscription->tutorProfile->user;
    expect($ledger->balance(Account::AcademyHeld, 'USD'))->toBe(-3000)->and($ledger->balance(Account::TeacherShare, userId: $teacher->id))->toBe(0);
    [$one, $two, $three] = $subscription->sessions()->orderBy('starts_at')->limit(3)->get()->all();

    academyUser($teacher);
    $this->postJson("/api/v1/teacher/academy/classes/{$one->id}/mark", ['status' => 'done'])->assertStatus(409);
    $this->travelTo($three->starts_at->addHour());
    $this->getJson('/api/v1/teacher/academy')->assertJsonCount(3, 'data.to_mark');
    $this->postJson("/api/v1/teacher/academy/classes/{$one->id}/mark", ['status' => 'done', 'note' => 'Learned three letters.'])->assertNoContent();
    $this->postJson("/api/v1/teacher/academy/classes/{$one->id}/mark", ['status' => 'done'])->assertStatus(409);
    // One class is $3.75, at ৳120 = ৳450.
    expect($ledger->balance(Account::TeacherShare, userId: $teacher->id))->toBe(-33750)->and($ledger->balance(Account::AcademyIncome))->toBe(-11250)
        ->and($ledger->balance(Account::AcademyHeld, 'USD'))->toBe(-2625);

    // The student did not come: the class counts. The teacher did not come: it is given again.
    $this->postJson("/api/v1/teacher/academy/classes/{$two->id}/mark", ['status' => 'missed'])->assertNoContent();
    $this->postJson("/api/v1/teacher/academy/classes/{$three->id}/mark", ['status' => 'teacher_missed'])->assertNoContent();
    expect($subscription->classesLeft())->toBe(6)->and($subscription->sessions()->where('status', 'planned')->count())->toBe(6);
    academyUser(TutorProfile::factory()->create()->user);
    $this->postJson("/api/v1/teacher/academy/classes/{$three->id}/mark", ['status' => 'done'])->assertNotFound();
});

test('a family cancels one class in time, and stops with a refund of the unused ones', function (): void {
    $subscription = academyStudent();
    $sessions = $subscription->sessions()->orderBy('starts_at')->get();
    academyUser($subscription->user);
    $this->postJson("/api/v1/family/classes/{$sessions[1]->id}/cancel")->assertNoContent();
    expect($subscription->sessions()->where('status', 'planned')->count())->toBe(8);

    $this->travelTo($sessions[0]->starts_at->subHours(2));
    $this->postJson("/api/v1/family/classes/{$sessions[0]->id}/cancel")->assertStatus(409)->assertJsonPath('code', 'too_late');
    $this->travelTo($sessions[0]->starts_at->addHour());
    app(Subscriptions::class)->mark($sessions[0], 'done', null);

    $this->postJson("/api/v1/family/students/{$subscription->id}/stop", ['refund' => true])->assertNoContent();
    expect(Refund::sole()->amount_minor)->toBe(2625)->and($subscription->refresh()->status)->toBe('ended')
        ->and($subscription->sessions()->where('status', 'planned')->count())->toBe(0)->and(app(Ledger::class)->balance(Account::AcademyHeld, 'USD'))->toBe(0);
    academyUser(person(Role::Family));
    $this->postJson("/api/v1/family/students/{$subscription->id}/stop", ['refund' => true])->assertNotFound();
});

test('a month renews, and classes that are left are carried over', function (): void {
    $subscription = academyStudent();
    academyUser($subscription->user);
    $this->postJson("/api/v1/family/students/{$subscription->id}/pay")->assertStatus(409);

    $this->travelTo(CarbonImmutable::parse('2027-04-05 06:00'));
    app(Subscriptions::class)->runDay();
    app(Subscriptions::class)->runDay();
    expect(UserNotification::where('event', 'academy_fee_due')->count())->toBe(1)->and($subscription->periods()->count())->toBe(2);
    payAcademy($subscription);
    expect($subscription->classesLeft())->toBe(16)->and($subscription->sessions()->where('status', 'planned')->count())->toBe(16)
        ->and($subscription->periods()->latest('id')->first()->starts_on->toDateString())->toBe('2027-04-10');
});

test('a new teacher takes over the classes that are left', function (): void {
    $subscription = academyStudent();
    $new = TutorProfile::factory()->create(['level' => 3]);
    academyUser(person(Role::Operations));
    $this->putJson("/api/v1/admin/academy/students/{$subscription->id}", [
        'tutor_profile_id' => $new->id, 'meeting_link' => 'https://meet.google.com/new-link-abc', 'times' => [['weekday' => 6, 'starts_at' => '09:30']],
    ])->assertNoContent();
    $planned = $subscription->sessions()->where('status', 'planned')->get();
    expect($planned)->toHaveCount(8)->and($planned->pluck('tutor_profile_id')->unique()->all())->toBe([$new->id])
        ->and($planned[0]->starts_at->setTimezone('Asia/Dubai')->format('D H:i'))->toBe('Sat 09:30');
    $this->getJson('/api/v1/admin/academy')->assertOk()->assertJsonPath('data.stats.students', 1);
    $this->getJson('/api/v1/admin/academy/students?search=Zayan')->assertJsonPath('data.0.teacher.name', $new->user->name);
});

test('the teacher writes a monthly report for the family', function (): void {
    $subscription = academyStudent();
    $report = ['rating' => 4, 'progress' => 'Zayan reads the first ten letters without help.', 'next_goals' => 'Joining letters'];
    academyUser($subscription->tutorProfile->user);
    $this->postJson("/api/v1/teacher/academy/students/{$subscription->id}/report", $report)->assertNoContent();
    $this->postJson("/api/v1/teacher/academy/students/{$subscription->id}/report", [...$report, 'rating' => 5])->assertNoContent();
    academyUser($subscription->user);
    $this->getJson('/api/v1/family/academy')->assertJsonCount(1, 'data.students.0.reports')->assertJsonPath('data.students.0.reports.0.rating', 5);
});

test('only finance changes prices, and running students keep theirs', function (): void {
    $subscription = academyStudent();
    $plan = AcademyPlan::firstWhere('classes', 8);
    $change = [...$plan->only(['name_en', 'name_bn', 'classes', 'minutes', 'is_popular', 'is_active']), 'prices' => ['USD' => 3500, 'GBP' => 2800, 'AED' => 12800]];
    academyUser(person(Role::Operations));
    $this->putJson("/api/v1/admin/academy/plans/{$plan->id}", $change)->assertForbidden();
    academyUser(person(Role::Finance));
    $this->putJson("/api/v1/admin/academy/plans/{$plan->id}", $change)->assertNoContent();
    expect(collect($this->getJson('/api/v1/pricing')->json('data.packages'))->firstWhere('slug', 'academy-2-days')['price_minor'])->toBe(3500);
    $this->getJson('/api/v1/admin/academy/plans')->assertOk()->assertJsonCount(3, 'data.plans');
    expect($plan->refresh()->prices['USD'])->toBe(3500)->and($subscription->refresh()->price_minor)->toBe(3000);
    $this->postJson('/api/v1/admin/academy/students', enrolment(TutorProfile::factory()->create(['level' => 3])))->assertForbidden();
    expect(User::firstWhere('phone', '+971501234567')->name)->toBe('Nazmul Huda');
});
