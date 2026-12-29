<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Payments\Checkout;
use App\Domain\Placements\PlacementFees;
use App\Domain\Tutors\TutorSearch;
use App\Models\Application;
use App\Models\Area;
use App\Models\FeeReviewRequest;
use App\Models\FeeSlab;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Placement;
use App\Models\Requirement;
use App\Models\Review;
use App\Models\TutorProfile;
use App\Models\UserNotification;

/** Pays the fee at the office, the shortest way through the checkout. */
function payFee(Placement $placement): Order
{
    $order = app(PlacementFees::class)->pay($placement);
    app(Checkout::class)->takeCash($order);

    return $order->refresh();
}

function mornings(int $days): void
{
    foreach (range(1, $days) as $day) {
        test()->travel(1)->days();
        app(PlacementFees::class)->runDay();
    }
}

/** @return list<string> */
function noticesTo(TutorProfile $tutor): array
{
    return UserNotification::where('user_id', $tutor->user_id)->orderBy('id')->get()->map(fn ($row): string => $row->event->value)->all();
}

beforeEach(function (): void {
    fakeSms();
    // Late enough in Dhaka that a day there and a day in UTC are the same.
    $this->travelTo('2027-03-01 06:00:00');
    Area::where('slug', 'mirpur')->update(['is_live' => true]);
    $this->guardian = person(Role::Guardian, ['name' => 'Farhana Akter']);
    $this->tutor = TutorProfile::factory()->teaching('Physics', 6000)->in('mirpur-10')->free([6, 1, 3])
        ->create(['user_id' => person(Role::Tutor, ['name' => 'Nusrat Jahan', 'gender' => 'female'])->id]);
    $this->tutor->verifications()->create(['level' => 2, 'status' => 'approved']);
    $this->placement = fn (int $daysAgo = 0, array $more = []): Placement => Placement::factory()->startedDaysAgo($daysAgo)->create([
        'requirement_id' => Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id, 'status' => 'started'])->id,
        'tutor_profile_id' => $this->tutor->id, ...$more,
    ]);
    $this->operations = person(Role::Operations);
});

it('starts when the guardian chooses and the tutor agrees, with the rate locked', function (): void {
    $requirement = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id, 'status' => 'demo']);
    $chosen = $requirement->applications()->create(['tutor_profile_id' => $this->tutor->id, 'status' => 'shortlisted', 'source' => 'tutor', 'match_percent' => 90]);
    $other = $requirement->applications()->create(['tutor_profile_id' => TutorProfile::factory()->create()->id, 'status' => 'applied', 'source' => 'tutor', 'match_percent' => 50]);
    $agreement = ['starts_on' => '2027-03-02', 'salary_minor' => 700000];

    $this->actingAs($this->guardian)->postJson("/api/v1/guardian/applications/{$other->id}/placement", $agreement)
        ->assertConflict()->assertJsonPath('code', 'not_shortlisted');
    $id = $this->postJson("/api/v1/guardian/applications/{$chosen->id}/placement", $agreement)->assertCreated()->json('data.id');
    $this->getJson('/api/v1/guardian/placements')->assertJsonPath('data.0.status', 'proposed')->assertJsonMissingPath('data.0.fee');

    $this->actingAs($this->tutor->user)->getJson('/api/v1/tutor/placements')->assertJsonPath('data.0.fee.amount_minor', 175000);
    $this->postJson("/api/v1/tutor/placements/{$id}/answer", ['accept' => true])->assertNoContent();
    $this->postJson("/api/v1/tutor/placements/{$id}/answer", ['accept' => false])->assertConflict();

    FeeSlab::query()->update(['rate_percent' => 50]);
    expect(Placement::sole()->fee_minor)->toBe(175000)
        ->and($requirement->fresh()->status->value)->toBe('started')
        ->and($chosen->fresh()->status->value)->toBe('chosen')
        ->and($other->fresh()->status->value)->toBe('declined')
        ->and(noticesTo($this->tutor))->toBe(['placement_proposed', 'placement_started']);
});

it('goes from day 0 to day 45 with every reminder, and paying lifts the pause', function (): void {
    $placement = ($this->placement)();
    mornings(24);
    expect(noticesTo($this->tutor))->toBe([])->and($placement->fresh()->feeState())->toBe('waiting');
    mornings(1);
    expect(noticesTo($this->tutor))->toBe(['fee_reminder']);
    mornings(5);
    expect($placement->fresh()->feeState())->toBe('due')->and($placement->fresh()->due_on->toDateString())->toBe('2027-04-07');
    mornings(10);
    expect(noticesTo($this->tutor))->toBe(array_fill(0, 3, 'fee_reminder'))->and($placement->fresh()->feeState())->toBe('overdue');
    mornings(4);
    expect(TutorSearch::visible()->count())->toBe(1);
    mornings(1);
    expect($placement->fresh()->feeState())->toBe('paused')->and(TutorSearch::visible()->count())->toBe(0)
        ->and(noticesTo($this->tutor))->toHaveCount(4)->toContain('fee_paused');
    mornings(3);
    expect(noticesTo($this->tutor))->toHaveCount(4);

    // A paused tutor can still log in, see the dues and pay.
    $this->actingAs($this->tutor->user)->getJson('/api/v1/tutor/dues')->assertJsonPath('data.paused', true)
        ->assertJsonPath('data.due_minor', 150000);
    payFee($placement);
    expect($placement->fresh()->feeState())->toBe('paid')->and($placement->fresh()->paid_on_time)->toBeFalse()
        ->and(TutorSearch::visible()->count())->toBe(1)
        ->and((int) LedgerEntry::where('account', 'placement_income')->sum('amount_minor'))->toBe(-150000)
        ->and((int) LedgerEntry::sum('amount_minor'))->toBe(0);
});

it('makes the fee due seven days after the first salary', function (): void {
    $placement = ($this->placement)(20);
    $this->actingAs($this->tutor->user);
    $this->postJson("/api/v1/tutor/placements/{$placement->id}/salary", ['paid_on' => '2027-03-02'])->assertUnprocessable();
    $this->postJson("/api/v1/tutor/placements/{$placement->id}/salary", ['paid_on' => '2027-02-28'])->assertNoContent();
    $this->postJson("/api/v1/tutor/placements/{$placement->id}/salary", ['paid_on' => '2027-03-01'])->assertConflict();
    expect($placement->fresh()->due_on->toDateString())->toBe('2027-03-07');

    $first = $this->postJson("/api/v1/tutor/placements/{$placement->id}/pay")->assertCreated()->json('data.order');
    $this->postJson("/api/v1/tutor/placements/{$placement->id}/pay")->assertJsonPath('data.order', $first);
    $this->getJson("/api/v1/orders/{$first}")->assertJsonPath('data.total_minor', 150000)->assertJsonPath('data.next', '/teacher/dues');
});

it('stops the clock while a review is open, and lowers or drops the fee', function (string $decision, ?int $fee, string $state, int $left): void {
    $placement = ($this->placement)(40);
    app(PlacementFees::class)->runDay();
    $order = app(PlacementFees::class)->pay($placement);
    $this->actingAs($this->tutor->user)
        ->postJson("/api/v1/tutor/placements/{$placement->id}/fee-review", ['reason' => 'not_paid'])->assertCreated();
    $this->postJson("/api/v1/tutor/placements/{$placement->id}/fee-review", ['reason' => 'not_paid'])->assertConflict();
    mornings(10);
    expect($placement->fresh()->paused_at)->toBeNull();

    $this->actingAs($this->operations)->postJson("/api/v1/admin/placements/{$placement->id}/fee-decision", [
        'decision' => $decision, 'fee_minor' => $fee, 'answer' => 'We called the guardian.',
    ])->assertNoContent();
    app(PlacementFees::class)->runDay();
    $placement->refresh();
    expect($placement->feeState())->toBe($state)->and($placement->fee_minor)->toBe($left)
        ->and($this->tutor->fresh()->priority_until !== null)->toBe($decision === 'waive')
        ->and($order->fresh()->status->value)->toBe($decision === 'keep' ? 'pending' : 'expired');
})->with([
    'waived' => ['waive', null, 'waived', 0],
    'reduced' => ['reduce', 50000, 'due', 50000],
    'kept' => ['keep', null, 'due', 150000],
]);

it('replaces a tutor for free within 30 days', function (): void {
    $late = ($this->placement)(31);
    $early = ($this->placement)(5);
    $this->actingAs($this->guardian);
    $end = ['reason' => 'not_satisfied', 'replace' => true];
    $this->postJson("/api/v1/guardian/placements/{$late->id}/end", $end)->assertConflict()->assertJsonPath('code', 'replacement_over');
    $this->postJson("/api/v1/guardian/placements/{$early->id}/end", $end)->assertNoContent();

    $requirement = $early->requirement->fresh();
    expect($requirement->status->value)->toBe('open')->and($requirement->replacement_due_at)->not->toBeNull()
        ->and($early->fresh()->status->value)->toBe('ended')
        // The team looks at the fee without anyone asking.
        ->and(FeeReviewRequest::sole()->reason->value)->toBe('ended_early');
    $this->postJson("/api/v1/guardian/placements/{$late->id}/end", [...$end, 'replace' => false])->assertNoContent();
    expect($late->requirement->fresh()->status->value)->toBe('closed');
});

it('shows a review once a week has passed, and staff can hide it', function (): void {
    $placement = ($this->placement)(6);
    $review = ['rating' => 4, 'comment' => 'Explains well.'];
    $this->actingAs($this->guardian)->postJson("/api/v1/guardian/placements/{$placement->id}/review", $review)->assertConflict();
    $this->travel(1)->days();
    $this->postJson("/api/v1/guardian/placements/{$placement->id}/review", [...$review, 'comment' => 'Call 01712345678'])->assertUnprocessable();
    $this->postJson("/api/v1/guardian/placements/{$placement->id}/review", $review)->assertCreated();
    $this->postJson("/api/v1/guardian/placements/{$placement->id}/review", $review)->assertConflict();

    $page = "/api/v1/tutors/{$this->tutor->slug}";
    $this->getJson($page)->assertJsonPath('data.rating', 4)->assertJsonPath('data.reviews.0.author', 'Farhana A.')
        ->assertJsonPath('data.reviews.0.comment', 'Explains well.');
    $this->actingAs($this->operations)->postJson("/api/v1/admin/placements/{$placement->id}/review", ['hide' => true])->assertNoContent();
    $this->getJson($page)->assertJsonPath('data.rating', null)->assertJsonPath('data.reviews', []);
    expect(Review::count())->toBe(1);
});

it('makes a tutor trusted after five fees on time, and takes it back after a pause', function (): void {
    foreach (range(1, 5) as $time) {
        expect($this->tutor->fresh()->level)->toBe(2);
        payFee(($this->placement)(10));
    }

    expect($this->tutor->fresh()->level)->toBe(5);
    $this->actingAs($this->tutor->user)->getJson('/api/v1/tutor/dues')->assertJsonPath('data.trusted.done', 5)->assertJsonPath('data.trusted.reached', true);
    ($this->placement)(50);
    app(PlacementFees::class)->runDay();
    expect($this->tutor->fresh()->level)->toBe(2);
});

it('keeps people away from placements that are not theirs', function (): void {
    $placement = ($this->placement)(3);
    $this->actingAs(person(Role::Guardian))->postJson("/api/v1/guardian/placements/{$placement->id}/end", ['reason' => 'other', 'replace' => false])->assertNotFound();
    $this->actingAs(TutorProfile::factory()->create()->user)->postJson("/api/v1/tutor/placements/{$placement->id}/pay")->assertNotFound();
    $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/placements')->assertForbidden();

    $coordinator = person(Role::AreaCoordinator);
    $this->actingAs($coordinator)->getJson('/api/v1/admin/placements')->assertJsonPath('meta.total', 0);
    $this->getJson("/api/v1/admin/placements/{$placement->id}/contacts")->assertNotFound();
    Area::where('slug', 'mirpur')->update(['coordinator_id' => $coordinator->id]);
    $this->getJson('/api/v1/admin/placements')->assertJsonPath('meta.total', 1);
});

it('gives staff the numbers, the week-1 list and an export', function (): void {
    ($this->placement)(8);
    ($this->placement)(40, ['fee_status' => 'due', 'due_on' => '2027-02-25']);
    ($this->placement)(33, ['fee_status' => 'due', 'due_on' => '2027-03-04']);
    $this->actingAs($this->operations);
    $this->getJson('/api/v1/admin/placements')->assertOk()
        ->assertJsonPath('stats.overdue_minor', 150000)->assertJsonPath('stats.week_count', 1)->assertJsonPath('stats.to_check', 3)
        ->assertJsonPath('ages.26-35.count', 1)->assertJsonPath('ages.36-45.count', 1);
    $checked = $this->getJson('/api/v1/admin/placements?tab=waiting')->assertJsonPath('meta.total', 1)->json('data.0.id');
    $this->postJson("/api/v1/admin/placements/{$checked}/check-in", ['kind' => 'week_one', 'outcome' => 'going_well'])->assertCreated();
    $this->getJson('/api/v1/admin/placements?tab=check')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/admin/placements?search=pl-'.(1000 + $checked))->assertJsonPath('meta.total', 1);
    expect($this->get('/api/v1/admin/placements/export?tab=overdue')->streamedContent())->toContain('Nusrat Jahan')->toContain('overdue');
    $late = $this->getJson('/api/v1/admin/placements?tab=overdue')->json('data.0.id');
    $this->postJson("/api/v1/admin/placements/{$late}/remind")->assertNoContent();
    $this->postJson("/api/v1/admin/placements/{$late}/remind")->assertConflict()->assertJsonPath('code', 'reminded_already');
});

it('starts at once when staff heard it from both sides', function (): void {
    $application = Application::create([
        'requirement_id' => Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id])->id,
        'tutor_profile_id' => $this->tutor->id, 'status' => 'shortlisted', 'source' => 'staff', 'match_percent' => 80,
    ]);
    $this->actingAs($this->operations)->postJson('/api/v1/admin/placements', [
        'application_id' => $application->id, 'starts_on' => '2027-03-01', 'salary_minor' => 600000,
    ])->assertCreated();
    expect(Placement::sole()->status->value)->toBe('active');
});
