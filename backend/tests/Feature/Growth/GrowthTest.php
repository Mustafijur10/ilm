<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Attribution;
use App\Domain\Growth\Campaigns;
use App\Domain\Growth\Referrals;
use App\Domain\Payments\Account;
use App\Domain\Payments\Ledger;
use App\Domain\Settings\Settings;
use App\Models\Area;
use App\Models\AreaWaitlist;
use App\Models\Campaign;
use App\Models\Credit;
use App\Models\Expense;
use App\Models\LedgerEntry;
use App\Models\MessageLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Placement;
use App\Models\Referral;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserNotification;

beforeEach(function (): void {
    $this->inbox = fakeSms();
    $this->travelTo('2027-03-10 06:00:00');
});

afterEach(function (): void {
    expect((int) LedgerEntry::sum('amount_minor'))->toBe(0);
});

function placementOf(User $guardian, User $tutor): Placement
{
    return Placement::factory()->create([
        'requirement_id' => Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $guardian->id, 'status' => 'started'])->id,
        'tutor_profile_id' => TutorProfile::factory()->create(['user_id' => $tutor->id])->id,
    ]);
}

function payTuitionFee(Placement $placement, string $method = 'bkash'): Order
{
    test()->actingAs($placement->tutorProfile->user);
    $order = test()->postJson("/api/v1/tutor/placements/{$placement->id}/pay")->assertCreated()->json('data.order');
    test()->postJson("/api/v1/orders/{$order}/pay", ['method' => $method, 'agree' => true])->assertOk();
    test()->get('/api/v1/payments/'.Payment::latest('id')->first()->key.'/return?result=paid')->assertStatus(303);

    return Order::firstWhere('reference', $order);
}

/** @return array<string, mixed> */
function smsCampaign(array $changes = []): array
{
    return [
        'kind' => 'sms', 'name' => 'Exam season', 'path' => '/tutors', 'is_draft' => false, 'role' => 'guardian',
        'text_en' => 'Exams are near. Find a tutor today.', 'text_bn' => 'পরীক্ষা সামনে। আজই শিক্ষক খুঁজুন।', 'sends_at' => '2027-03-10T08:00:00Z', ...$changes,
    ];
}

it('shows totals that match the ledger for a full month', function (): void {
    $guardian = person(Role::Guardian);
    $this->travelTo('2027-02-20 06:00:00');
    payTuitionFee(placementOf($guardian, person(Role::Tutor)));
    // Shortly after midnight in Dhaka, still February in UTC.
    $this->travelTo('2027-02-28 18:30:00');
    payTuitionFee(placementOf($guardian, person(Role::Tutor)), 'nagad');
    $this->travelTo('2027-03-10 06:00:00');
    payTuitionFee(placementOf($guardian, $tutor = person(Role::Tutor, ['name' => 'Nusrat Jahan'])));
    app(Ledger::class)->post('teacher', 'teacher:1', 'BDT', [[Account::ClassIncome, 80000, null], [Account::TeacherShare, -80000, $tutor->id]]);

    $this->actingAs(person(Role::Finance));
    $expense = ['day' => '2027-03-01', 'category' => 'marketing', 'channel' => 'facebook', 'note' => 'Boosted post', 'amount_minor' => 40000, 'method' => 'bank'];
    $this->postJson('/api/v1/admin/finance/expenses', [...$expense, 'channel' => null])->assertJsonValidationErrors('channel');
    $this->postJson('/api/v1/admin/finance/expenses', [...$expense, 'day' => '2027-01-31'])->assertJsonValidationErrors('day');
    $this->postJson('/api/v1/admin/finance/expenses', $expense)->assertCreated();
    $this->postJson('/api/v1/admin/finance/expenses', [...$expense, 'day' => '2027-02-10', 'category' => 'office', 'channel' => null, 'note' => 'Chairs', 'amount_minor' => 30000])->assertCreated();

    $report = $this->getJson('/api/v1/admin/finance')->assertOk()->json('data');
    $fees = -(int) LedgerEntry::where('account', Account::PlacementIncome)->sum('amount_minor');
    expect($fees)->toBe(450000)
        ->and($report['income']['placement_income'])->toBe(300000)
        ->and($report['income']['class_income'])->toBe(-80000)
        ->and($report['costs']['cost_marketing'])->toBe(40000)
        ->and($report['costs']['gateway_fees'])->toBe((int) LedgerEntry::where('account', Account::GatewayFees)->whereRelation('journal', 'created_at', '>=', '2027-02-28 18:00:00')->sum('amount_minor'))
        ->and($report['profit'])->toBe($report['revenue'] - $report['cost'])
        ->and($report['before']['revenue'])->toBe(150000)
        ->and($report['first_month'])->toBe('2027-02')
        ->and(collect($report['collected'])->pluck('amount_minor', 'method')->all())->toEqual(['bkash' => 150000, 'nagad' => 150000])
        ->and($report['payouts']['teachers'])->toBe(['count' => 1, 'amount_minor' => 80000]);

    // Both months together are the whole ledger.
    $february = $this->getJson('/api/v1/admin/finance?month=2027-02')->json('data');
    $all = LedgerEntry::whereIn('account', [...Account::income(), ...Account::costs()])->sum('amount_minor');
    expect($february['profit'] + $report['profit'])->toBe(-(int) $all)->and($february['costs']['cost_office'])->toBe(30000);

    $this->getJson('/api/v1/admin/finance/transactions')->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.type', 'payment')->assertJsonPath('data.0.who', 'Nusrat Jahan')->assertJsonPath('data.0.amount_minor', 150000)
        ->assertJsonPath('data.1.type', 'expense')->assertJsonPath('data.1.amount_minor', -40000);
    $this->getJson('/api/v1/admin/finance/transactions?type=expense')->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', Expense::first()->reference());
    $csv = $this->get('/api/v1/admin/finance/export?month=2027-03')->assertOk()->streamedContent();
    expect($csv)->toContain('Boosted post', '-400.00', '1500.00')->and(substr_count(trim($csv), "\n"))->toBe(3);

    $id = Expense::first()->id;
    $this->postJson("/api/v1/admin/finance/expenses/{$id}/void")->assertNoContent();
    $this->postJson("/api/v1/admin/finance/expenses/{$id}/void")->assertConflict()->assertJsonPath('code', 'expense_closed');
    $this->getJson('/api/v1/admin/finance')->assertJsonPath('data.costs.cost_marketing', 0);
    $this->getJson('/api/v1/admin/finance/expenses')->assertJsonPath('data.0.voided', true);
    $this->getJson('/api/v1/admin/finance?month=2027-04')->assertUnprocessable();

    $this->getJson('/api/v1/admin/dashboard')->assertJsonCount(12, 'data.money.months')
        ->assertJsonPath('data.money.months.11.revenue_minor', 220000)->assertJsonPath('data.money.months.10.revenue_minor', 150000);
});

it('remembers where a visitor came from and pays for one referral once', function (): void {
    $referrer = person(Role::Tutor, ['name' => 'Tania Sultana']);
    $code = app(Referrals::class)->codeOf($referrer);
    $campaign = Campaign::create(['kind' => 'link', 'name' => 'Partner', 'channel' => 'partner', 'code' => 'school-ab12', 'is_draft' => false, 'starts_on' => '2027-03-01']);
    $join = function (string $source, array $more): User {
        $this->flushSession();
        auth()->forgetGuards();
        $this->withCredentials()->withUnencryptedCookie(Attribution::COOKIE, $source)->postJson('/api/v1/auth/register', registration($more))->assertSuccessful();
        $this->postJson('/api/v1/auth/otp/verify', ['code' => $this->inbox->lastCode()])->assertOk();

        return User::latest('id')->first();
    };
    $friend = $join("c=facebook&r={$code}", []);
    $second = $join('c=search&k=school-ab12', ['phone' => '01712345422', 'email' => 'b@example.com']);
    $third = $join('c[]=x&k=nothing&r=NOBODY1', ['phone' => '01712345423', 'email' => 'c@example.com']);
    expect($friend->channel->value)->toBe('referral')->and($second->channel->value)->toBe('partner')->and($second->campaign_id)->toBe($campaign->id)
        ->and($third->channel)->toBeNull()->and(Referral::sole()->user_id)->toBe($friend->id);

    $this->flushSession();
    $placements = [placementOf($friend, person(Role::Tutor)), placementOf($friend, person(Role::Tutor))];
    array_walk($placements, fn (Placement $placement) => payTuitionFee($placement));
    expect(app(Ledger::class)->balance(Account::TeacherShare, userId: $referrer->id))->toBe(-50000)
        ->and(UserNotification::where('user_id', $referrer->id)->where('event', 'referral_reward')->count())->toBe(1);

    $this->actingAs($referrer)->getJson('/api/v1/referrals')->assertJsonPath('data.earned_minor', 50000)
        ->assertJsonPath('data.people.0.name', 'Farhana')->assertJsonPath('data.link', config('ilm.site_url')."/?ref={$code}");
    $this->actingAs(person(Role::Operations))->getJson('/api/v1/referrals')->assertForbidden();
});

it('gives guardians credit, but nothing for a tuition with themselves', function (): void {
    $guardian = person(Role::Guardian);
    [$other, $own] = [person(Role::Tutor), person(Role::Tutor)];

    foreach ([$other, $own] as $tutor) {
        Referral::create(['referrer_id' => $guardian->id, 'user_id' => $tutor->id]);
    }

    payTuitionFee(placementOf($guardian, $own));
    expect(Credit::balanceOf($guardian))->toBe(0);
    payTuitionFee(placementOf(person(Role::Guardian), $other));
    expect(Credit::balanceOf($guardian))->toBe(20000);
});

it('sends an SMS campaign once, only to people who want offers', function (): void {
    $mirpur = person(Role::Guardian, ['area_id' => areaId('mirpur-10')]);
    person(Role::Guardian, ['area_id' => areaId('mirpur-10'), 'offers_by_sms' => false]);
    person(Role::Guardian, ['area_id' => areaId('dhanmondi')]);
    $this->actingAs(person(Role::ContentEditor));
    $area = ['area_id' => areaId('mirpur')];
    $this->postJson('/api/v1/admin/marketing/audience', ['role' => 'guardian', ...$area])->assertJsonPath('data.people', 1);
    $this->postJson('/api/v1/admin/marketing/audience', ['role' => 'finance'])->assertJsonValidationErrors('role');
    $this->postJson('/api/v1/admin/marketing/campaigns', smsCampaign(['sends_at' => '2027-03-10T18:00:00Z']))->assertJsonValidationErrors('sends_at');
    $this->postJson('/api/v1/admin/marketing/campaigns', smsCampaign(['path' => '//evil.test']))->assertJsonValidationErrors('path');
    $this->postJson('/api/v1/admin/marketing/campaigns', smsCampaign($area))->assertNoContent();
    $campaign = Campaign::sole();

    app(Campaigns::class)->sendDue();
    expect($campaign->fresh()->state())->toBe('scheduled');
    $this->travelTo('2027-03-10 08:01:00');
    app(Campaigns::class)->sendDue();
    app(Campaigns::class)->sendDue();
    expect($campaign->fresh()->recipients)->toBe(1)->and(UserNotification::where('event', 'campaign')->pluck('user_id')->all())->toBe([$mirpur->id])
        ->and(end($this->inbox->messages)['message'])->toContain("/tutors?k={$campaign->code}");
    $this->putJson("/api/v1/admin/marketing/campaigns/{$campaign->id}", smsCampaign(['sends_at' => '2027-03-11T08:00:00Z']))->assertConflict()->assertJsonPath('code', 'campaign_sent');
    $this->deleteJson("/api/v1/admin/marketing/campaigns/{$campaign->id}")->assertConflict();

    $this->actingAs($mirpur)->putJson('/api/v1/offers', ['offers_by_sms' => false])->assertNoContent();
    expect(app(Campaigns::class)->audience(Role::Guardian, null, null)->count())->toBe(1);
});

it('shows which channels bring tuitions and what they cost', function (): void {
    $found = person(Role::Guardian, ['channel' => 'facebook']);
    placementOf($found, person(Role::Tutor, ['gender' => 'female']));
    Requirement::factory()->create(['guardian_id' => person(Role::Guardian)->id]);
    AreaWaitlist::create(['area_id' => areaId('mirpur-10'), 'phone' => '+8801712000001', 'locale' => 'bn']);
    $this->actingAs(person(Role::SuperAdmin));
    $this->postJson('/api/v1/admin/finance/expenses', ['day' => '2027-03-02', 'category' => 'marketing', 'channel' => 'facebook', 'note' => 'Advert', 'amount_minor' => 90000, 'method' => 'bkash'])->assertCreated();
    $this->postJson('/api/v1/admin/marketing/campaigns', ['kind' => 'link', 'name' => 'Leaflets', 'path' => '/', 'is_draft' => false, 'channel' => 'partner', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-20'])->assertNoContent();

    $data = $this->getJson('/api/v1/admin/marketing')->assertOk()->json('data');
    $channels = collect($data['channels'])->keyBy('channel');
    expect($channels['facebook'])->toMatchArray(['requests' => 1, 'started' => 1, 'spend_minor' => 90000])
        ->and($channels[''])->toMatchArray(['requests' => 1, 'started' => 0])
        ->and($data['stats']['cost_per_start_minor'])->toBe(90000)
        ->and($data['waitlist'][0])->toMatchArray(['id' => areaId('mirpur'), 'people' => 1, 'open' => false])
        ->and($data['campaigns'][0]['state'])->toBe('running');
    $this->deleteJson('/api/v1/admin/marketing/campaigns/'.$data['campaigns'][0]['id'])->assertNoContent();
});

it('tells everybody who waited once their area opens', function (): void {
    AreaWaitlist::create(['area_id' => areaId('mirpur-10'), 'phone' => '+8801712000001', 'locale' => 'bn']);
    app(Settings::class)->update('areas', ['min_tutors' => 0, 'min_female_percent' => 0]);
    $this->actingAs(person(Role::SuperAdmin));
    $mirpur = areaId('mirpur');

    foreach ([true, false, true] as $live) {
        $this->patchJson("/api/v1/admin/areas/{$mirpur}", ['is_live' => $live])->assertSuccessful();
    }

    expect(Area::find($mirpur)->is_live)->toBeTrue()->and(MessageLog::where('recipient', '+8801712000001')->count())->toBe(1);
});

it('finds people and references, but only what staff may open', function (): void {
    $guardian = person(Role::Guardian, ['name' => 'Farhana Akter', 'phone' => '+8801712345421']);
    $placement = placementOf($guardian, person(Role::Tutor, ['name' => 'Nusrat Jahan']));
    payTuitionFee($placement);
    $order = Order::sole();

    $this->actingAs(person(Role::Operations));
    $this->getJson('/api/v1/admin/search?q=nusrat')->assertJsonPath('data.tutors.0.title', 'Nusrat Jahan')->assertJsonCount(1, 'data.placements')->assertJsonMissingPath('data.orders');
    $this->getJson('/api/v1/admin/search?q=01712345421')->assertJsonCount(1, 'data.requirements')->assertJsonMissingPath('data.tutors');
    $this->getJson('/api/v1/admin/search?q='.strtolower($placement->reference()))->assertJsonPath('data.placements.0.title', $placement->reference());
    $this->getJson('/api/v1/admin/search?q=%25%25')->assertExactJson(['data' => []]);
    $this->getJson('/api/v1/admin/search?q=a')->assertUnprocessable();

    $this->actingAs(person(Role::Finance));
    $this->getJson('/api/v1/admin/search?q='.$order->reference)->assertJsonPath('data.orders.0.title', $order->reference)->assertJsonMissingPath('data.placements');
    $this->actingAs(person(Role::AreaCoordinator))->getJson('/api/v1/admin/search?q=nusrat')->assertExactJson(['data' => []]);
    $this->actingAs($guardian)->getJson('/api/v1/admin/search?q=nusrat')->assertForbidden();
    $this->getJson('/api/v1/admin/finance')->assertForbidden();
    $this->getJson('/api/v1/admin/marketing')->assertForbidden();
});
