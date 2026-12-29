<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Consultancy\Bookings;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\Refunds;
use App\Models\Consultant;
use App\Models\ConsultBooking;
use App\Models\ConsultCategory;
use App\Models\ConsultDispute;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ConsultancySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(ConsultancySeeder::class);
    // 10 AM in Dhaka.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 04:00', 'UTC'));
});

/** @return array<string, mixed> */
function wish(array $changes = []): array
{
    // 6 PM in Dhaka today.
    return ['kind' => 'full', 'mode' => 'video', 'starts_at' => '2027-03-10T12:00:00Z', 'topic' => 'I sleep badly before exams.', 'terms' => true, ...$changes];
}

function payConsult(string $path): void
{
    test()->postJson('/api/v1/orders/'.basename($path).'/pay', ['method' => 'bkash', 'agree' => true])->assertOk();
    test()->get('/api/v1/payments/'.Payment::latest('id')->first()->key.'/return?result=paid')->assertStatus(303);
}

function booked(Consultant $consultant, ?User $client = null, array $changes = []): ConsultBooking
{
    $client ??= person(Role::Guardian);
    test()->actingAs($client);
    payConsult(test()->postJson("/api/v1/consultants/{$consultant->slug}/bookings", wish($changes))->assertOk()->json('data.path'));

    return ConsultBooking::latest('id')->first();
}

function privateExpert(): Consultant
{
    return Consultant::factory()->create(['consult_category_id' => ConsultCategory::firstWhere('slug', 'mental-health')->id]);
}

it('gives a time to one person only', function (): void {
    $expert = Consultant::factory()->create();
    $this->getJson('/api/v1/consultancy')->assertOk()->assertJsonPath('data.0.experts', 1)->assertJsonPath('data.0.from_minor', 100000);
    $kinds = $this->getJson("/api/v1/consultants/{$expert->slug}")->assertOk()->json('data.kinds');
    // At least two hours ahead: 12 PM is the first, and a shorter session costs 60%.
    expect($kinds[1]['slots'][0])->toStartWith('2027-03-10T06:00:00')->and($kinds[0])->toMatchArray(['kind' => 'short', 'price_minor' => 60000])->and($kinds)->toHaveCount(2);

    $first = $this->actingAs(person(Role::Guardian))->postJson("/api/v1/consultants/{$expert->slug}/bookings", wish())->assertOk()->json('data.path');
    $book = fn (User $user, array $changes = []) => $this->actingAs($user)->postJson("/api/v1/consultants/{$expert->slug}/bookings", wish($changes));
    $second = person(Role::Student);

    foreach (['2027-03-10T12:00:00Z', '2027-03-10T12:30:00Z', '2027-03-10T11:30:00Z', '2027-03-10T12:10:00Z', '2027-03-10T04:30:00Z', '2027-05-10T12:00:00Z'] as $time) {
        $book($second, ['starts_at' => $time])->assertStatus(409)->assertJsonPath('code', 'slot_taken');
    }

    $book($second, ['kind' => 'follow_up', 'starts_at' => '2027-03-10T14:00:00Z'])->assertStatus(409);
    // The first one did not pay in time: the time is free again, and a late payment goes back.
    $this->travel(16)->minutes();
    payConsult($book($second)->assertOk()->json('data.path'));
    expect(ConsultBooking::where('status', 'confirmed')->sole()->user_id)->toBe($second->id)
        ->and(Order::firstWhere('reference', basename($first))->status->value)->toBe('pending');
});

it('holds the money until the session took place', function (): void {
    $expert = Consultant::factory()->create();
    $booking = booked($expert);
    $ledger = app(Ledger::class);
    expect($ledger->balance(Account::ConsultHeld))->toBe(-100000)->and($ledger->balance(Account::TeacherShare, userId: $expert->user_id))->toBe(0);
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/enter")->assertStatus(409);

    $this->travelTo($booking->starts_at->subMinutes(5));
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/enter")->assertOk();
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/messages", ['body' => 'Hello'])->assertCreated();
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/end")->assertForbidden();
    $this->actingAs($expert->user)->postJson("/api/v1/consult-bookings/{$booking->id}/enter")->assertOk();
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/look", ['after' => 0])->assertJsonPath('data.other_here', true)->assertJsonPath('data.messages.0.body', 'Hello');
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/end")->assertStatus(409);
    $this->travelTo($booking->starts_at->addMinutes(40));
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/end")->assertNoContent();

    expect($booking->refresh()->status)->toBe('completed')->and($ledger->balance(Account::ConsultHeld))->toBe(0)
        ->and($ledger->balance(Account::TeacherShare, userId: $expert->user_id))->toBe(-85000)->and($ledger->balance(Account::ConsultIncome))->toBe(-15000);
    $this->getJson('/api/v1/earnings')->assertOk()->assertJsonPath('data.waiting_minor', 85000);

    $this->actingAs($booking->user)->postJson("/api/v1/consult-bookings/{$booking->id}/review", ['rating' => 5])->assertNoContent();
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/review", ['rating' => 1])->assertStatus(409);
    expect($expert->refresh()->rating)->toBe(5.0);
    // Now a cheaper follow-up can be booked.
    $this->getJson("/api/v1/consultants/{$expert->slug}")->assertJsonPath('data.kinds.2.kind', 'follow_up')->assertJsonPath('data.kinds.2.price_minor', 40000);
});

it('keeps what is said from staff', function (): void {
    $expert = privateExpert();
    $booking = booked($expert);
    $this->actingAs($expert->user)->putJson("/api/v1/consultant/bookings/{$booking->id}/notes", ['note' => 'Secret note', 'plan' => 'Go to bed at ten.'])->assertNoContent();
    $this->getJson("/api/v1/consultant/bookings/{$booking->id}")->assertJsonPath('data.note', 'Secret note')->assertJsonPath('data.topic', 'I sleep badly before exams.');
    $mine = $this->actingAs($booking->user)->getJson('/api/v1/consult-bookings')->assertJsonPath('data.0.plan', 'Go to bed at ten.')->content();
    expect($mine)->not->toContain('Secret note');
    $row = (array) DB::table('consult_bookings')->find($booking->id);
    expect(json_encode($row))->not->toContain('sleep')->not->toContain('Secret')->not->toContain('ten.');

    $this->actingAs(person(Role::SuperAdmin));
    $seen = $this->getJson('/api/v1/admin/consultancy')->assertOk()->assertJsonPath('data.0.client', null)->content();
    $seen .= $this->getJson("/api/v1/admin/consultancy/consultants/{$expert->id}")->assertOk()->content();
    $seen .= $this->get('/api/v1/admin/consultancy/export')->assertOk()->streamedContent();
    expect($seen)->toContain('Private client')->not->toContain($booking->user->name)->not->toContain('sleep')->not->toContain('Secret');
    $this->getJson('/api/v1/admin/consultancy?search='.urlencode($booking->user->name))->assertJsonCount(0, 'data');
    expect(MessageLog::all()->toJson())->not->toContain('Mental')->not->toContain($expert->user->name);

    foreach (['', '/slots'] as $path) {
        $this->getJson("/api/v1/consult-bookings/{$booking->id}{$path}")->assertNotFound();
    }

    $this->postJson("/api/v1/consult-bookings/{$booking->id}/enter")->assertNotFound();
    $this->actingAs(Consultant::factory()->create()->user)->getJson("/api/v1/consultant/bookings/{$booking->id}")->assertNotFound();
});

it('cancels free up to six hours before, and moves twice', function (): void {
    $expert = Consultant::factory()->create();
    $booking = booked($expert);
    $free = $this->getJson("/api/v1/consult-bookings/{$booking->id}/slots")->assertOk()->json('data');
    expect($free)->toContain('2027-03-10T12:30:00.000000Z');
    $move = fn (string $time) => $this->postJson("/api/v1/consult-bookings/{$booking->id}/move", ['starts_at' => $time]);
    $move('2027-03-11T12:00:00Z')->assertNoContent();
    $move('2027-03-11T12:30:00Z')->assertNoContent();
    $move('2027-03-12T12:30:00Z')->assertStatus(409)->assertJsonPath('code', 'moved_enough');
    $this->travelTo(CarbonImmutable::parse('2027-03-11 07:00', 'UTC'));
    $this->postJson("/api/v1/consult-bookings/{$booking->id}/cancel")->assertStatus(409)->assertJsonPath('code', 'consult_too_late');
    // The expert can always cancel, and the client loses nothing.
    $this->actingAs($expert->user)->postJson("/api/v1/consult-bookings/{$booking->id}/cancel")->assertNoContent();
    expect($booking->refresh()->status)->toBe('cancelled')->and(app(Ledger::class)->balance(Account::ConsultHeld))->toBe(0)
        ->and(Order::sole()->status->value)->toBe('refunded');
});

it('settles sessions that nobody ended', function (): void {
    $expert = Consultant::factory()->create();
    $missed = booked($expert);
    $noShow = booked($expert, null, ['starts_at' => '2027-03-10T14:00:00Z']);
    $this->travelTo($noShow->starts_at->subMinutes(20));
    app(Bookings::class)->run(app(Refunds::class));
    expect($missed->refresh()->status)->toBe('expert_missed')->and($noShow->refresh()->reminded_at)->not->toBeNull();
    $this->travelTo($noShow->starts_at);
    $this->actingAs($expert->user)->postJson("/api/v1/consult-bookings/{$noShow->id}/enter")->assertOk();
    $this->travel(2)->hours();
    app(Bookings::class)->run(app(Refunds::class));
    expect($missed->refresh()->status)->toBe('expert_missed')->and($noShow->refresh()->status)->toBe('no_show')
        ->and(app(Ledger::class)->balance(Account::ConsultHeld))->toBe(0)->and(app(Ledger::class)->balance(Account::TeacherShare, userId: $expert->user_id))->toBe(-85000)
        ->and(MessageLog::where('event', 'consult_missed')->count())->toBe(1);

    // The client says it was different; staff give half of it back.
    $this->actingAs($noShow->user)->postJson("/api/v1/consult-bookings/{$noShow->id}/dispute", ['reason' => 'technical'])->assertCreated();
    $this->postJson("/api/v1/consult-bookings/{$noShow->id}/dispute", ['reason' => 'other'])->assertStatus(409);
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/consultancy/disputes')->assertOk()->assertJsonPath('data.0.left_minor', 100000);
    $dispute = ConsultDispute::sole();
    $this->postJson("/api/v1/admin/consultancy/disputes/{$dispute->id}/decision", ['refund_minor' => 50000, 'warn' => true, 'answer' => 'Half for both.'])->assertNoContent();
    expect(app(Ledger::class)->balance(Account::TeacherShare, userId: $expert->user_id))->toBe(-42500)->and(app(Ledger::class)->balance(Account::ConsultIncome))->toBe(-7500);
});

it('lets a visitor book with a confirmed phone', function (): void {
    $inbox = fakeSms();
    $expert = Consultant::factory()->create();
    $this->postJson("/api/v1/consultants/{$expert->slug}/bookings", wish())->assertJsonValidationErrors(['name', 'phone']);
    $this->postJson("/api/v1/consultants/{$expert->slug}/bookings", wish(['name' => 'Rafi Hasan', 'phone' => '01712345678']))->assertOk()->assertJsonPath('data.next', 'verify');
    $path = $this->postJson('/api/v1/auth/otp/verify', ['code' => $inbox->lastCode()])->assertOk()->json('data.path');
    payConsult($path);
    $user = User::firstWhere('phone', '+8801712345678');
    expect($user->role())->toBe(Role::Student)->and($user->must_change_password)->toBeTrue()->and(ConsultBooking::sole()->topic)->toBe('I sleep badly before exams.');
});

it('checks experts before clients see them', function (): void {
    Storage::fake('local');
    $user = person(Role::Consultant);
    $category = ConsultCategory::firstWhere('slug', 'mental-health');
    $this->actingAs($user)->getJson('/api/v1/consultant/profile')->assertOk()->assertJsonPath('data.status', 'draft');
    $profile = [
        'consult_category_id' => $category->id, 'gender' => 'female', 'title' => 'Clinical psychologist', 'focus' => 'Anxiety and exam stress', 'about' => 'Ten years in a hospital in Dhaka.',
        'languages' => ['bn'], 'modes' => ['video', 'chat'], 'fee_minor' => 120000, 'minutes' => 50,
    ];
    $this->postJson('/api/v1/consultant/submit')->assertStatus(409)->assertJsonPath('code', 'consult_profile_incomplete');
    $this->putJson('/api/v1/consultant/profile', $profile)->assertNoContent();
    $this->putJson('/api/v1/consultant/times', ['times' => [['weekday' => 3, 'starts_at' => '18:00', 'ends_at' => '17:00']], 'days_off' => []])->assertJsonValidationErrors('times.0.ends_at');
    $this->putJson('/api/v1/consultant/times', ['times' => [['weekday' => 3, 'starts_at' => '17:00', 'ends_at' => '20:00']], 'days_off' => ['2027-03-17']])->assertNoContent();
    $this->post('/api/v1/consultant/credentials', ['kind' => 'cv', 'title' => 'My CV', 'file' => UploadedFile::fake()->image('cv.png')], ['Accept' => 'application/json'])->assertCreated();
    $this->postJson('/api/v1/consultant/submit')->assertStatus(409)->assertJsonPath('code', 'documents_incomplete');
    $this->post('/api/v1/consultant/credentials', ['kind' => 'licence', 'title' => 'Licence', 'number' => 'A-123', 'file' => UploadedFile::fake()->image('l.png')], ['Accept' => 'application/json'])->assertCreated();
    $this->postJson('/api/v1/consultant/submit')->assertNoContent();
    $expert = Consultant::sole();
    $this->getJson("/api/v1/consultants/{$expert->slug}")->assertNotFound();

    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/consultancy/consultants')->assertForbidden();
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/admin/consultancy/consultants?status=review')->assertJsonPath('data.0.credentials.1.number', 'A-123');
    $this->get("/api/v1/admin/consultancy/credentials/{$expert->credentials[1]->id}")->assertOk();
    $this->postJson("/api/v1/admin/consultancy/consultants/{$expert->id}/decision", ['status' => 'returned'])->assertJsonValidationErrors('staff_note');
    $this->postJson("/api/v1/admin/consultancy/consultants/{$expert->id}/decision", ['status' => 'verified'])->assertNoContent();
    // Only Wednesdays, and not on the day off.
    $slots = $this->getJson("/api/v1/consultants/{$expert->slug}")->assertOk()->json('data.kinds.1.slots');
    expect(array_values(array_unique(array_map(fn (string $slot): string => substr($slot, 0, 10), $slots))))->toBe(['2027-03-10', '2027-03-24']);
});

it('sets commission per category for new sessions', function (): void {
    $expert = Consultant::factory()->create();
    $booking = booked($expert);
    $category = $expert->category;
    $change = [...$category->only(['name_en', 'name_bn', 'body_en', 'body_bn', 'proof', 'is_private', 'is_featured', 'is_active']), 'commission_percent' => 12];
    $this->actingAs(person(Role::Operations))->putJson("/api/v1/admin/consultancy/categories/{$category->id}", $change)->assertForbidden();
    $this->actingAs(person(Role::Finance))->putJson("/api/v1/admin/consultancy/categories/{$category->id}", $change)->assertNoContent();
    $this->postJson('/api/v1/admin/consultancy/categories', [...$change, 'name_en' => 'Sports'])->assertNoContent();
    $this->getJson('/api/v1/admin/consultancy/categories')->assertOk()->assertJsonCount(11, 'data');
    expect($booking->refresh()->commission_percent)->toBe(15)->and(booked($expert, null, ['starts_at' => '2027-03-10T14:00:00Z'])->commission_percent)->toBe(12);
});
