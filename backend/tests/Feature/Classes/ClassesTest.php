<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Classes\Classrooms;
use App\Domain\Classes\ClassSessions;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** @return array<string, mixed> */
function student(array $changes = []): array
{
    return ['student_name' => 'Rafi Hasan', 'trial' => false, 'terms' => true, ...$changes];
}

/** Pays an open order in test mode. */
function payOrder(string $order): void
{
    test()->postJson("/api/v1/orders/{$order}/pay", ['method' => 'bkash', 'agree' => true])->assertOk();
    $payment = Payment::latest('id')->first();
    test()->get("/api/v1/payments/{$payment->key}/return?result=paid")->assertStatus(303);
}

/** A learner with a paid seat. */
function seat(Classroom $classroom, ?User $user = null, string $name = 'Rafi Hasan'): Enrolment
{
    $user ??= person(Role::Student);
    test()->actingAs($user);
    $path = test()->postJson("/api/v1/classrooms/{$classroom->slug}/join", student(['student_name' => $name]))->assertOk()->json('data.path');
    payOrder(basename($path));

    return Enrolment::where('classroom_id', $classroom->id)->where('user_id', $user->id)->where('student_name', $name)->firstOrFail();
}

/** @return array<string, mixed> */
function classroomData(array $changes = []): array
{
    return [
        'title' => 'SSC Mathematics evening batch', 'about' => 'Four lessons a week.', 'category_id' => Category::query()->openSkills()->value('id'),
        'audience' => 'mixed', 'is_recorded' => false, 'seats' => 25, 'fee_minor' => 120000, 'starts_on' => Enrolment::today()->addDays(2)->toDateString(),
        'chapters' => 10, 'chapters_done' => 0, 'times' => [['weekday' => 0, 'starts_at' => '19:00', 'minutes' => 60], ['weekday' => 2, 'starts_at' => '19:00', 'minutes' => 60]],
        ...$changes,
    ];
}

beforeEach(function (): void {
    $this->seed();
    $this->sms = fakeSms();
    // Noon in Dhaka, so the lesson at 18:00 is still ahead.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00', 'Asia/Dhaka'));
});

it('gives a new student an account, a paid seat and a login by SMS', function (): void {
    $classroom = Classroom::factory()->create();
    $this->postJson("/api/v1/classrooms/{$classroom->slug}/join", student(['phone' => '01711112222', 'guardian_phone' => '01811112222']))
        ->assertOk()->assertJsonPath('data.next', 'verify');
    expect(User::firstWhere('phone', '+8801711112222'))->toBeNull();

    $path = $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])
        ->assertOk()->assertJsonPath('data.user.role', 'student')->json('data.path');
    $user = User::firstWhere('phone', '+8801711112222');
    $order = basename($path);
    expect($user->must_change_password)->toBeFalse()->and($user->studentProfile->guardian_phone)->toBe('+8801811112222')
        ->and(Enrolment::sole()->status)->toBe(EnrolmentStatus::Pending)
        ->and(collect($this->sms->messages)->where('to', '+8801711112222'))->toHaveCount(1);

    payOrder($order);
    expect(Enrolment::sole())->status->toBe(EnrolmentStatus::Active)->paid_until->toDateString()->toBe('2027-04-09');
    app('auth')->forgetGuards();
    $this->getJson("/api/v1/orders/{$order}")->assertOk()->assertJsonPath('data.login_sent', true)->assertJsonPath('data.status', 'paid');
    $this->getJson('/api/v1/student/overview')->assertForbidden()->assertJsonPath('code', 'password_change_required');

    $login = collect($this->sms->messages)->first(fn (array $sms): bool => str_contains($sms['message'], 'password: '));
    preg_match('/password: (\S+)/', $login['message'], $match);
    expect($login['message'])->toContain('01711112222', $classroom->title)
        ->and(MessageLog::where('event', 'login')->sole()->data)->toBeNull();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['login' => '01711112222', 'password' => $match[1]])->assertOk()->assertJsonPath('data.next', 'home');
    $this->postJson('/api/v1/auth/password/first', ['password' => 'mine12345', 'password_confirmation' => 'mine12345'])->assertOk();
    $this->getJson('/api/v1/student/overview')->assertOk()->assertJsonPath('data.classes', 1);

    // ILM keeps 10%.
    $ledger = app(Ledger::class);
    expect($ledger->balance(Account::TeacherShare, userId: $classroom->tutorProfile->user_id))->toBe(-135000)
        ->and($ledger->balance(Account::ClassIncome))->toBe(-15000);
});

it('lets people with an account join with the code, but no staff and no tutors', function (): void {
    $classroom = Classroom::factory()->create();
    $guardian = person(Role::Guardian, ['phone' => '+8801711112233']);
    $this->postJson("/api/v1/classrooms/{$classroom->slug}/join", student(['phone' => '01711112233']))->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])->assertOk()->assertJsonPath('data.user.role', 'guardian');
    expect(Enrolment::sole()->user_id)->toBe($guardian->id)->and($guardian->refresh()->first_password)->toBeNull();

    foreach ([Role::Tutor, Role::Finance] as $role) {
        $this->actingAs(person($role))->postJson("/api/v1/classrooms/{$classroom->slug}/join", student())->assertConflict()->assertJsonPath('code', 'other_account');
    }

    $this->actingAs(person(Role::Student, ['status' => AccountStatus::Suspended]))
        ->postJson("/api/v1/classrooms/{$classroom->slug}/join", student())->assertForbidden();
});

it('never sells more seats than there are', function (): void {
    $classroom = Classroom::factory()->create(['seats' => 1]);
    $first = person(Role::Student);
    $path = $this->actingAs($first)->postJson("/api/v1/classrooms/{$classroom->slug}/join", student())->assertOk()->json('data.path');
    // Asking again shows the same order.
    expect($this->postJson("/api/v1/classrooms/{$classroom->slug}/join", student())->json('data.path'))->toBe($path);

    $second = person(Role::Student);
    $this->actingAs($second)->postJson("/api/v1/classrooms/{$classroom->slug}/join", student())->assertConflict()->assertJsonPath('code', 'class_full');
    $this->postJson("/api/v1/classrooms/{$classroom->slug}/waitlist", ['phone' => '01711112244'])->assertCreated();

    // The first one did not pay in time, but still pays after the seat was sold.
    $this->actingAs($first)->postJson('/api/v1/orders/'.basename($path).'/pay', ['method' => 'bkash', 'agree' => true])->assertOk();
    $late = Payment::latest('id')->first();
    $this->travel(31)->minutes();
    seat($classroom, $second);
    $this->get("/api/v1/payments/{$late->key}/return?result=paid");
    expect($classroom->enrolments()->where('status', EnrolmentStatus::Active)->count())->toBe(1)
        ->and(Order::firstWhere('reference', basename($path))->status->value)->not->toBe('paid')
        ->and(Refund::sole()->amount_minor)->toBe(150000);
});

it('opens a free trial once and keeps the homework closed', function (): void {
    $classroom = Classroom::factory()->create();
    $this->postJson("/api/v1/classrooms/{$classroom->slug}/join", student(['phone' => '01711112255', 'trial' => true]))->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->sms->lastCode()])->assertOk();
    $enrolment = Enrolment::sole();
    expect($enrolment->status)->toBe(EnrolmentStatus::Trial)->and($enrolment->user->must_change_password)->toBeTrue()
        ->and($enrolment->trial_ends_at->setTimezone('Asia/Dhaka')->format('H:i'))->toBe('19:00');

    $this->actingAs($enrolment->user)->postJson('/api/v1/auth/password/first', ['password' => 'mine12345', 'password_confirmation' => 'mine12345'])->assertOk();
    $this->getJson("/api/v1/student/classes/{$enrolment->id}")->assertOk()->assertJsonPath('data.inside', true)->assertJsonCount(1, 'data.lessons');
    $this->travel(1)->days();
    $this->getJson("/api/v1/student/classes/{$enrolment->id}")->assertOk()->assertJsonPath('data.inside', false)->assertJsonCount(0, 'data.materials');
    $this->postJson("/api/v1/classrooms/{$classroom->slug}/join", student(['trial' => true]))->assertConflict()->assertJsonPath('code', 'trial_used');
    $this->travel(10)->days();
    app(Enrolments::class)->runDay();
    expect($enrolment->refresh()->status)->toBe(EnrolmentStatus::Ended);
});

it('asks for the next month, waits some days and then frees the seat', function (): void {
    $classroom = Classroom::factory()->create();
    [$pays, $forgets] = [seat($classroom), seat($classroom, name: 'Tamim')];
    $this->actingAs($pays->user)->postJson("/api/v1/student/classes/{$pays->id}/pay")->assertConflict()->assertJsonPath('code', 'paid_already');

    $this->travelTo(CarbonImmutable::parse('2027-04-04 08:30', 'Asia/Dhaka'));
    app(Enrolments::class)->runDay();
    app(Enrolments::class)->runDay();
    expect(UserNotification::where('user_id', $pays->user_id)->where('event', 'class_fee_due')->count())->toBe(1);
    $order = $this->postJson("/api/v1/student/classes/{$pays->id}/pay")->assertOk()->json('data.order');
    payOrder($order);
    expect($pays->refresh()->paid_until->toDateString())->toBe('2027-05-09');

    $this->travelTo(CarbonImmutable::parse('2027-04-12 08:30', 'Asia/Dhaka'));
    app(Enrolments::class)->runDay();
    expect($forgets->refresh())->status->toBe(EnrolmentStatus::Active)->state()->toBe('due');
    $this->travel(1)->days();
    app(Enrolments::class)->runDay();
    expect($forgets->refresh())->status->toBe(EnrolmentStatus::Ended)->end_reason->toBe('not_paid')
        ->and($pays->refresh()->status)->toBe(EnrolmentStatus::Active);
});

it('lets students leave and use the days they paid', function (): void {
    $enrolment = seat(Classroom::factory()->create());
    $this->postJson("/api/v1/student/classes/{$enrolment->id}/leave")->assertNoContent();
    expect($enrolment->refresh()->isInside())->toBeTrue();
    $this->travelTo(CarbonImmutable::parse('2027-04-10 08:30', 'Asia/Dhaka'));
    app(Enrolments::class)->runDay();
    expect($enrolment->refresh())->status->toBe(EnrolmentStatus::Ended)->end_reason->toBe('left');

    $this->actingAs(person(Role::Student))->postJson("/api/v1/student/classes/{$enrolment->id}/leave")->assertNotFound();
});

it('adds the days of a pause and returns unused days when a class closes', function (): void {
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $teacher = $classroom->tutorProfile->user;
    $this->travel(10)->days();
    $this->actingAs($teacher)->postJson("/api/v1/teacher/classrooms/{$classroom->id}/pause", ['paused' => true])->assertNoContent();
    expect($classroom->sessions()->ahead()->count())->toBe(0);
    $this->travel(5)->days();
    $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/pause", ['paused' => false])->assertNoContent();
    expect($enrolment->refresh()->paid_until->toDateString())->toBe('2027-04-14')->and($classroom->sessions()->ahead()->count())->toBeGreaterThan(20);

    $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/close")->assertNoContent();
    // 20 of 36 days are left.
    expect(Refund::sole()->amount_minor)->toBe(intdiv(150000 * 20, 36))->and($enrolment->refresh()->end_reason)->toBe('class_closed');
    $this->getJson('/api/v1/classrooms')->assertJsonCount(0, 'data');
});

it('returns the share of the teacher together with a refund', function (): void {
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $order = Order::sole();
    $this->travel(2)->days();
    $this->postJson("/api/v1/orders/{$order->reference}/refund", ['reason' => 'not_happy'])->assertNoContent();
    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/class-refunds')->assertOk()
        ->assertJsonPath('data.0.facts.in_policy', true)->assertJsonPath('data.0.facts.days', 2);
    app(Refunds::class)->approve(Refund::sole());
    expect($enrolment->refresh()->end_reason)->toBe('refunded')
        ->and(app(Ledger::class)->balance(Account::TeacherShare))->toBe(0);
});

it('takes a classroom from draft to live', function (): void {
    $teacher = TutorProfile::factory()->create()->user;
    $id = $this->actingAs($teacher)->postJson('/api/v1/teacher/classrooms', classroomData())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/teacher/classrooms', classroomData(['audience' => 'girls']))->assertConflict()->assertJsonPath('code', 'female_teacher_only');
    $this->postJson('/api/v1/teacher/classrooms', classroomData(['title' => 'Call 01711112222 now', 'times' => []]))->assertUnprocessable()->assertJsonValidationErrors(['title', 'times']);
    $this->postJson("/api/v1/teacher/classrooms/{$id}/submit")->assertOk()->assertJsonPath('data.order', null);
    $classroom = Classroom::findOrFail($id);
    $this->getJson("/api/v1/classrooms/{$classroom->slug}")->assertNotFound();

    $staff = person(Role::Operations);
    $this->actingAs($staff)->postJson("/api/v1/admin/classrooms/{$id}/decision", ['approve' => false])->assertUnprocessable();
    $this->postJson("/api/v1/admin/classrooms/{$id}/decision", ['approve' => true])->assertNoContent();
    // Two lessons a week, planned four weeks ahead, once.
    app(ClassSessions::class)->planAll();
    expect($classroom->sessions()->count())->toBe(8);
    $this->getJson("/api/v1/classrooms/{$classroom->slug}")->assertOk()->assertJsonPath('data.times.0.starts_at', '19:00')->assertJsonMissingPath('data.teacher.phone');
    $this->getJson('/api/v1/admin/classrooms')->assertOk()->assertJsonPath('stats.live', 1);
    $this->getJson("/api/v1/admin/classrooms/{$id}")->assertOk();
});

it('asks for the listing fee first when there is one', function (): void {
    app(Settings::class)->update('classes', ['listing_fee_minor' => 50000]);
    $classroom = Classroom::factory()->create(['status' => 'draft']);
    $order = $this->actingAs($classroom->tutorProfile->user)->postJson("/api/v1/teacher/classrooms/{$classroom->id}/submit")->assertOk()->json('data.order');
    expect($classroom->refresh()->status->value)->toBe('draft');
    payOrder($order);
    expect($classroom->refresh()->status->value)->toBe('review');
});

it('keeps price and times of a running class and moves planned lessons', function (): void {
    $classroom = Classroom::factory()->create();
    seat($classroom);
    $this->actingAs($classroom->tutorProfile->user);
    $this->putJson("/api/v1/teacher/classrooms/{$classroom->id}", classroomData(['fee_minor' => 990000, 'starts_on' => '2027-03-01']))->assertNoContent();
    expect($classroom->refresh())->fee_minor->toBe(150000)->title->toBe('SSC Mathematics evening batch')
        ->and($classroom->sessions()->ahead()->get()->map(fn (ClassSession $lesson): string => $lesson->starts_at->setTimezone('Asia/Dhaka')->format('H:i'))->unique()->all())->toBe(['19:00']);

    $copy = $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/copy", ['title' => 'SSC Mathematics second batch', 'starts_on' => '2027-04-01'])->assertCreated()->json('data.id');
    $classroom->waitlist()->create(['phone' => '+8801711110000', 'locale' => 'en']);
    app(Classrooms::class)->submit(Classroom::find($copy));
    app(Classrooms::class)->decide(Classroom::find($copy), true, null);
    expect(collect($this->sms->messages)->where('to', '+8801711110000'))->toHaveCount(1);
});

it('gives, collects and marks homework', function (): void {
    Storage::fake('local');
    Storage::fake('private');
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $teacher = $classroom->tutorProfile->user;
    $id = $this->actingAs($teacher)->postJson("/api/v1/teacher/classrooms/{$classroom->id}/assignments", ['title' => 'Chapter 1', 'marks' => 20, 'due' => '2027-03-12T20:00'])
        ->assertCreated()->json('data.id');
    $this->post("/api/v1/teacher/classrooms/{$classroom->id}/materials", ['title' => 'Notes', 'file' => UploadedFile::fake()->create('n.pdf', 40, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();

    $this->actingAs($enrolment->user)->getJson('/api/v1/student/overview')->assertJsonPath('data.work_count', 1);
    $this->post("/api/v1/student/assignments/{$id}/submission", ['file' => UploadedFile::fake()->create('w.pdf', 40, 'application/pdf')], ['Accept' => 'application/json'])->assertNoContent();
    $sent = $this->getJson("/api/v1/student/assignments/{$id}")->assertOk()->json('data.submission.id');
    $material = $classroom->materials()->sole();
    $this->get("/api/v1/class-files/material/{$material->id}")->assertOk();
    expect($material->viewers()->count())->toBe(1);

    // Somebody else's files stay closed.
    $other = seat($classroom, name: 'Tamim');
    $this->actingAs($other->user)->get("/api/v1/class-files/submission/{$sent}")->assertNotFound();
    $this->actingAs(person(Role::Student))->get("/api/v1/class-files/material/{$material->id}")->assertNotFound();
    $this->getJson("/api/v1/student/assignments/{$id}")->assertNotFound();
    $this->actingAs(person(Role::Tutor))->getJson("/api/v1/teacher/assignments/{$id}")->assertNotFound();

    $this->actingAs($teacher)->get("/api/v1/class-files/submission/{$sent}")->assertOk();
    $this->getJson("/api/v1/teacher/assignments/{$id}")->assertJsonPath('data.missing', ['Tamim']);
    $this->postJson("/api/v1/teacher/submissions/{$sent}/check", ['mark' => 21])->assertUnprocessable();
    $this->postJson("/api/v1/teacher/submissions/{$sent}/check", ['mark' => 18, 'feedback' => 'Good'])->assertNoContent();
    $this->deleteJson("/api/v1/teacher/assignments/{$id}")->assertConflict();
    $this->actingAs($enrolment->user)->postJson("/api/v1/student/assignments/{$id}/submission", ['text' => 'Again'])->assertConflict()->assertJsonPath('code', 'work_checked');
});

it('marks tests by itself and hides the answers until the end', function (): void {
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $id = $this->actingAs($classroom->tutorProfile->user)->postJson("/api/v1/teacher/classrooms/{$classroom->id}/tests", [
        'title' => 'Week 1', 'opens' => '2027-03-10T10:00', 'closes' => '2027-03-10T18:00', 'minutes' => 10,
        'questions' => [['text' => '2 + 2?', 'options' => ['3', '4'], 'answer' => 1], ['text' => '3 × 3?', 'options' => ['9', '6'], 'answer' => 0]],
    ])->assertCreated()->json('data.id');

    $this->actingAs($enrolment->user)->getJson("/api/v1/student/tests/{$id}")->assertOk()->assertJsonCount(0, 'data.questions')->assertJsonPath('data.count', 2);
    $started = $this->postJson("/api/v1/student/tests/{$id}/start")->assertOk();
    expect($started->json('data.questions.0'))->toBe(['text' => '2 + 2?', 'options' => ['3', '4']])->and($started->json('data.seconds_left'))->toBe(600);
    $done = $this->postJson("/api/v1/student/tests/{$id}/finish", ['answers' => [1, 1]])->assertOk()->assertJsonPath('data.score', 1);
    expect($done->json('data.questions.0'))->not->toHaveKey('answer');
    $this->postJson("/api/v1/student/tests/{$id}/finish", ['answers' => [1, 0]])->assertConflict();
    $this->travel(7)->hours();
    $this->getJson("/api/v1/student/tests/{$id}")->assertJsonPath('data.questions.1.answer', 0);
    $this->actingAs($classroom->tutorProfile->user)->getJson("/api/v1/teacher/tests/{$id}")->assertJsonPath('data.attempts.0.score', 1);
});

it('plans, cancels and records lessons', function (): void {
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $this->actingAs($classroom->tutorProfile->user);
    $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/lessons", ['day' => '2027-03-11', 'time' => '09:00', 'minutes' => 45, 'topic' => 'Extra'])->assertCreated();
    [$today, $extra] = $classroom->sessions()->ahead()->limit(2)->get();
    expect($extra->topic)->toBe('Extra');
    $this->postJson("/api/v1/teacher/lessons/{$today->id}/attendance", ['present' => [$enrolment->id]])->assertConflict();
    $this->postJson("/api/v1/teacher/lessons/{$extra->id}/cancel")->assertNoContent();
    $this->postJson("/api/v1/teacher/lessons/{$extra->id}/cancel")->assertConflict();
    $this->travelTo($today->endsAt()->addHour());
    $this->postJson("/api/v1/teacher/lessons/{$today->id}/attendance", ['present' => [$enrolment->id]])->assertNoContent();
    $this->patchJson("/api/v1/teacher/lessons/{$today->id}", ['topic' => 'Motion'])->assertNoContent();
    $this->getJson("/api/v1/teacher/classrooms/{$classroom->id}")->assertOk()->assertJsonPath('data.students.0.attendance_percent', 100);
    foreach (['overview', 'classrooms', 'students', 'schedule'] as $page) {
        $this->getJson("/api/v1/teacher/{$page}")->assertOk();
    }
    $this->actingAs($enrolment->user);
    foreach (['classes', 'schedule', 'profile', "classes/{$enrolment->id}"] as $page) {
        $this->getJson("/api/v1/student/{$page}")->assertOk();
    }
    $this->getJson('/api/v1/student/overview')->assertJsonPath('data.attendance_percent', 100);
});

it('sends messages and shares notes', function (): void {
    $classroom = Classroom::factory()->create();
    $enrolment = seat($classroom);
    $enrolment->user->studentProfile()->create(['guardian_phone' => '+8801811110000']);
    $this->actingAs($classroom->tutorProfile->user);
    $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/posts", ['body' => 'Pay me at 01711112222'])->assertUnprocessable();
    $this->postJson("/api/v1/teacher/classrooms/{$classroom->id}/posts", ['body' => 'Rafi missed two lessons.', 'enrolment_id' => $enrolment->id])->assertCreated();
    expect(collect($this->sms->messages)->where('to', '+8801811110000'))->toHaveCount(1);
    $note = $this->postJson('/api/v1/notes', ['title' => 'Formulas', 'body' => 'v = u + at', 'classroom_id' => $classroom->id, 'shared' => true])->assertCreated()->json('data.id');

    $this->actingAs($enrolment->user)->getJson('/api/v1/notes')->assertJsonPath('data.shared.0.title', 'Formulas');
    $this->putJson("/api/v1/notes/{$note}", ['title' => 'Mine'])->assertNotFound();
    $this->postJson('/api/v1/notes', ['title' => 'x', 'shared' => true, 'classroom_id' => $classroom->id])->assertUnprocessable();
    $this->putJson('/api/v1/student/profile', ['name' => 'Rafi H', 'guardian_phone' => '01811110001'])->assertNoContent();
    $this->putJson('/api/v1/auth/password', ['current_password' => 'wrong', 'password' => 'mine12345', 'password_confirmation' => 'mine12345'])->assertUnprocessable();
    $this->putJson('/api/v1/auth/password', ['current_password' => 'password1', 'password' => 'mine12345', 'password_confirmation' => 'mine12345'])->assertNoContent();
});

it('shows staff which logins did not arrive and sends them again', function (): void {
    $classroom = Classroom::factory()->create();
    $student = app(FirstLogin::class)->createStudent('+8801711112266', ['name' => 'Mim', 'locale' => 'en']);
    seat($classroom, $student);
    MessageLog::where('event', 'login')->sole()->markFailed(new RuntimeException('down'));
    $this->sms = fakeSms();
    $this->flushSession();

    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/access')->assertForbidden();
    $this->actingAs(person(Role::Operations));
    $this->getJson('/api/v1/admin/access')->assertOk()->assertJsonPath('data.stats.failed', 1)->assertJsonPath('data.failed.0.name', 'Mim');
    $this->postJson("/api/v1/admin/access/accounts/{$student->id}/login")->assertNoContent();
    expect($this->sms->messages)->toHaveCount(1);
    $this->travel(2)->days();
    $this->getJson('/api/v1/admin/access')->assertJsonPath('data.stats.expired', 1)->assertJsonPath('data.stats.failed', 0);
    $this->getJson('/api/v1/admin/access/accounts?state=expired&search=Mim')->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/admin/access/accounts/'.person(Role::Guardian)->id.'/login')->assertNotFound();
});

it('counts what teachers and ILM earned in a month', function (): void {
    $classroom = Classroom::factory()->create();
    seat($classroom);
    seat($classroom);
    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/class-revenue')->assertOk()
        ->assertJsonPath('data.rows.0.gross_minor', 300000)->assertJsonPath('data.rows.0.teacher_minor', 270000)->assertJsonPath('data.rows.0.students', 2);
    $this->getJson('/api/v1/admin/class-revenue?month=2027-02')->assertJsonCount(0, 'data.rows');
});

test('taken seats are shown wherever a classroom appears', function (): void {
    $classroom = Classroom::factory()->create();
    $seat = seat($classroom);
    $this->getJson('/api/v1/classrooms')->assertJsonPath('data.0.taken', 1);
    $this->getJson("/api/v1/classrooms/{$classroom->slug}")->assertJsonPath('data.taken', 1);
    $this->actingAs($seat->user)->getJson('/api/v1/student/classes')->assertJsonPath('data.0.classroom.taken', 1);
    $this->actingAs($classroom->tutorProfile->user)->getJson("/api/v1/teacher/classrooms/{$classroom->id}")->assertJsonPath('data.taken', 1);
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/classrooms')->assertJsonPath('data.0.taken', 1);
});

test('a classroom does not need a number of chapters', function (): void {
    $this->actingAs(Classroom::factory()->create()->tutorProfile->user)
        ->postJson('/api/v1/teacher/classrooms', classroomData(['chapters' => null]))->assertCreated();
});
