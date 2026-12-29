<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Matching\Matcher;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Tutors\MatchScore;
use App\Models\Application;
use App\Models\Area;
use App\Models\AreaWaitlist;
use App\Models\Category;
use App\Models\ContactReveal;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\UserNotification;

function skillId(string $name): int
{
    return Category::where('kind', 'skill')->where('name_en', $name)->value('id');
}

/** @return array<string, mixed> */
function wish(array $changes = []): array
{
    return [
        'subject_ids' => [skillId('Physics')], 'student_gender' => 'female', 'mode' => 'home', 'area_id' => areaId('mirpur-10'),
        'days' => [6, 1, 3], 'slot' => 'evening', 'salary_minor' => 600000, 'relation' => 'mother', ...$changes,
    ];
}

/** @return list<string> */
function eventsOf(User $user): array
{
    return UserNotification::where('user_id', $user->id)->orderBy('id')->get()->map(fn ($row): string => $row->event->value)->all();
}

beforeEach(function (): void {
    $this->sms = fakeSms();
    Area::where('slug', 'mirpur')->update(['is_live' => true]);
    $this->guardian = person(Role::Guardian, ['name' => 'Farhana Akter']);
    $this->tutor = TutorProfile::factory()->teaching('Physics', 6000)->in('mirpur-10')->free([6, 1, 3])
        ->create(['user_id' => person(Role::Tutor, ['name' => 'Nusrat Jahan', 'gender' => 'female'])->id]);
    $this->asGuardian = fn () => $this->actingAs($this->guardian);
    $this->asTutor = fn () => $this->actingAs($this->tutor->user);
});

it('goes from a posted requirement to an agreed demo', function (): void {
    ($this->asGuardian)();
    $id = $this->postJson('/api/v1/guardian/requirements', wish())->assertCreated()->assertJsonPath('data.status', 'open')->json('data.id');
    expect(eventsOf($this->tutor->user))->toBe(['new_job']);

    ($this->asTutor)();
    $this->getJson('/api/v1/tutor/jobs')->assertOk()->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.fee.fee_minor', 150000)->assertJsonPath('can_apply', true);
    $this->postJson("/api/v1/tutor/jobs/{$id}/applications", ['message' => 'I live nearby.'])->assertCreated();
    $this->postJson("/api/v1/tutor/jobs/{$id}/applications")->assertConflict()->assertJsonPath('code', 'already_applied');

    ($this->asGuardian)();
    $application = $this->getJson("/api/v1/guardian/requirements/{$id}")->assertOk()
        ->assertJsonPath('data.applications.0.tutor.name', 'Nusrat Jahan')->json('data.applications.0.id');
    $this->postJson("/api/v1/applications/{$application}/phone")->assertConflict()->assertJsonPath('code', 'not_shortlisted');
    $this->postJson("/api/v1/guardian/requirements/{$id}/applications/{$application}/decision", ['shortlist' => true])->assertNoContent();
    $this->postJson("/api/v1/applications/{$application}/phone")->assertJsonPath('data.phone', $this->tutor->user->phone);
    $this->postJson("/api/v1/applications/{$application}/demo", ['starts_at' => now('Asia/Dhaka')->addDay()->format('Y-m-d\TH:i')])->assertNoContent();
    // Nobody accepts their own proposal.
    $this->postJson("/api/v1/applications/{$application}/demo/answer", ['accept' => true])->assertConflict();

    ($this->asTutor)();
    $this->postJson("/api/v1/applications/{$application}/phone")->assertJsonPath('data.phone', $this->guardian->phone);
    $this->postJson("/api/v1/applications/{$application}/demo/answer", ['accept' => true])->assertNoContent();
    $this->getJson('/api/v1/tutor/applications')->assertJsonPath('data.0.demo.status', 'accepted')
        ->assertJsonPath('data.0.requirement.status', 'demo');

    expect(ContactReveal::count())->toBe(2)
        ->and(eventsOf($this->tutor->user))->toBe(['new_job', 'shortlisted', 'demo_proposed'])
        ->and(eventsOf($this->guardian))->toBe(['application_received', 'demo_accepted']);
});

it('lets the tutor propose another demo time', function (): void {
    $job = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id]);
    $application = $job->applications()->create(['tutor_profile_id' => $this->tutor->id, 'status' => 'shortlisted']);
    $url = "/api/v1/applications/{$application->id}/demo";
    ($this->asGuardian)()->postJson($url, ['starts_at' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertNoContent();
    ($this->asTutor)()->postJson($url, ['starts_at' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertNoContent();
    // The first proposal is gone, so the tutor has nothing left to answer.
    $this->postJson("{$url}/answer", ['accept' => true])->assertConflict()->assertJsonPath('code', 'demo_gone');
    ($this->asGuardian)()->postJson("{$url}/answer", ['accept' => false])->assertNoContent();

    expect($application->demos()->pluck('status')->map->value->all())->toBe(['replaced', 'declined'])
        ->and($job->fresh()->status)->toBe(RequirementStatus::Open);
});

it('keeps the guardian private on the job board', function (): void {
    $job = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id]);
    ($this->asTutor)();

    foreach (['/api/v1/tutor/jobs', "/api/v1/tutor/jobs/{$job->id}"] as $url) {
        expect($this->getJson($url)->assertOk()->getContent())->not->toContain('Farhana')
            ->not->toContain(substr($this->guardian->phone, 4));
    }
});

it('shows a tutor only the jobs that can be theirs', function (array $job, bool $shown): void {
    Requirement::factory()->forSubjects($job['subject'] ?? 'Physics')
        ->create([...collect($job)->except(['subject', 'area'])->all(), ...(isset($job['area']) ? ['area_id' => areaId($job['area'])] : [])]);

    ($this->asTutor)()->getJson('/api/v1/tutor/jobs')->assertOk()->assertJsonCount($shown ? 1 : 0, 'data');
})->with([
    'fits' => [[], true],
    'near by' => [['area' => 'pallabi'], true],
    'another part of the city' => [['area' => 'gulshan'], false],
    'another subject' => [['subject' => 'Tajweed'], false],
    'only a man' => [['tutor_gender' => 'male'], false],
    'online, but this tutor teaches at home' => [['mode' => 'online', 'area_id' => null], false],
    'the guardian is not approved yet' => [['published_at' => null], false],
    'closed' => [['status' => 'closed'], false],
]);

it('refuses tutors who are not verified or not the wanted gender', function (array $job, array $tutor): void {
    $id = Requirement::factory()->forSubjects('Physics')->create($job)->id;
    $this->tutor->update($tutor);

    ($this->asTutor)()->postJson("/api/v1/tutor/jobs/{$id}/applications")->assertConflict()->assertJsonPath('code', 'job_not_for_you');
})->with([
    'not verified' => [[], ['level' => 1]],
    'wrong gender' => [['tutor_gender' => 'male'], []],
]);

it('waits for the guardian to be approved before telling tutors', function (): void {
    $this->guardian->update(['status' => AccountStatus::PendingReview]);
    ($this->asGuardian)()->postJson('/api/v1/guardian/requirements', wish())->assertCreated();
    expect(eventsOf($this->tutor->user))->toBe([]);

    $this->actingAs(person(Role::Operations))
        ->postJson("/api/v1/admin/approvals/{$this->guardian->id}/decision", ['decision' => 'approved'])->assertSuccessful();
    expect(eventsOf($this->tutor->user))->toBe(['new_job']);
});

it('keeps a requirement on the waitlist until its area opens', function (): void {
    Area::where('slug', 'mirpur')->update(['is_live' => false]);
    ($this->asGuardian)()->postJson('/api/v1/guardian/requirements', wish())->assertJsonPath('data.status', 'waitlisted');
    expect(eventsOf($this->tutor->user))->toBe([]);

    $this->actingAs(person(Role::SuperAdmin));
    $this->putJson('/api/v1/admin/settings/areas', ['min_tutors' => 1, 'min_female_percent' => 0])->assertSuccessful();
    $this->patchJson('/api/v1/admin/areas/'.areaId('mirpur'), ['is_live' => true])->assertNoContent();

    expect(Requirement::sole()->status)->toBe(RequirementStatus::Open)
        ->and(eventsOf($this->guardian))->toBe(['area_opened'])
        ->and(eventsOf($this->tutor->user))->toBe(['new_job']);
});

it('checks what guardians write', function (): void {
    ($this->asGuardian)()->postJson('/api/v1/guardian/requirements', wish([
        'subject_ids' => [], 'area_id' => null, 'days' => [8], 'salary_minor' => 100, 'note' => 'Call 01712345678 please',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['subject_ids', 'area_id', 'days.0', 'salary_minor', 'note']);
});

it('limits open requirements and lets guardians close them', function (): void {
    Requirement::factory()->count(5)->create(['guardian_id' => $this->guardian->id]);
    ($this->asGuardian)()->postJson('/api/v1/guardian/requirements', wish())->assertConflict()->assertJsonPath('code', 'too_many_requirements');
    $first = Requirement::first();
    $this->postJson("/api/v1/guardian/requirements/{$first->id}/close", ['reason' => 'not_needed'])->assertNoContent();
    $this->postJson("/api/v1/guardian/requirements/{$first->id}/close", ['reason' => 'not_needed'])->assertConflict();
    $this->postJson('/api/v1/guardian/requirements', wish())->assertCreated();
});

it('hides requirements and applications from other people', function (): void {
    $job = Requirement::factory()->create(['guardian_id' => $this->guardian->id]);
    $application = $job->applications()->create(['tutor_profile_id' => $this->tutor->id, 'status' => 'shortlisted']);

    $this->actingAs(person(Role::Guardian));
    $this->getJson("/api/v1/guardian/requirements/{$job->id}")->assertNotFound();
    $this->postJson("/api/v1/applications/{$application->id}/phone")->assertNotFound();
    $this->getJson('/api/v1/tutor/jobs')->assertForbidden();
    $this->getJson('/api/v1/admin/requirements')->assertForbidden();
    ($this->asTutor)()->postJson('/api/v1/guardian/requirements', wish())->assertForbidden();
});

it('scores a tutor with the weights of the plan', function (): void {
    $job = Requirement::factory()->forSubjects('Physics', 'Chemistry')->create(['salary_minor' => 480000, 'area_id' => areaId('kazipara'), 'days' => [6, 0]]);
    $row = app(Matcher::class)->candidates($job, 5)->sole();

    // One of two subjects, a neighbouring part, one of two days, asks a quarter too much, level 2, 3 years.
    expect(MatchScore::points($row['factors']))->toMatchArray([
        'subject' => ['points' => 13, 'of' => 25], 'location' => ['points' => 10, 'of' => 20], 'time' => ['points' => 8, 'of' => 15],
        'budget' => ['points' => 8, 'of' => 15], 'qualification' => ['points' => 3, 'of' => 10], 'experience' => ['points' => 6, 'of' => 10],
        'reviews' => ['points' => null, 'of' => 5],
    ])->and($row['percent'])->toBe(48);
});

it('lets staff match by hand', function (): void {
    $job = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id, 'created_at' => now()->subHours(30)]);
    $this->actingAs(person(Role::Operations));
    $this->getJson('/api/v1/admin/requirements')->assertOk()->assertJsonPath('data.needs_match.count', 1)
        ->assertJsonPath('stale', 1)->assertJsonPath('data.needs_match.cards.0.reference', $job->reference());
    $this->getJson("/api/v1/admin/requirements/{$job->id}")->assertJsonPath('data.candidates.0.name', 'Nusrat Jahan')
        ->assertJsonPath('data.guardian.phone', $this->guardian->phone);
    $this->postJson("/api/v1/admin/requirements/{$job->id}/suggestions", ['tutor_ids' => [$this->tutor->id]])->assertNoContent();
    $this->postJson("/api/v1/admin/requirements/{$job->id}/suggestions", ['tutor_ids' => [$this->tutor->id]])->assertConflict();
    $this->getJson('/api/v1/admin/requirements')->assertJsonPath('data.applications.count', 1)->assertJsonPath('stale', 0);

    expect(eventsOf($this->guardian))->toBe(['shortlist_sent'])->and(eventsOf($this->tutor->user))->toBe(['suggested'])
        ->and(Application::sole()->source)->toBe('staff');
});

it('takes requirements by phone, for new and known guardians', function (): void {
    $this->actingAs(person(Role::Operations));
    $this->postJson('/api/v1/admin/requirements', wish(['name' => 'Karim Uddin', 'phone' => '01811112222']))->assertCreated();
    $this->postJson('/api/v1/admin/requirements', wish(['name' => 'Someone', 'phone' => $this->guardian->phone]))->assertCreated();
    $this->postJson('/api/v1/admin/requirements', wish(['name' => 'Tutor', 'phone' => $this->tutor->user->phone]))
        ->assertConflict()->assertJsonPath('code', 'number_not_guardian');

    $new = User::firstWhere('phone', '+8801811112222');
    expect($new->role())->toBe(Role::Guardian)->and($new->status)->toBe(AccountStatus::Active)
        ->and(eventsOf($new))->toContain(NoticeEvent::RequirementPosted->value)
        ->and($this->guardian->fresh()->name)->toBe('Farhana Akter');
});

it('shows coordinators only their own areas', function (): void {
    $coordinator = person(Role::AreaCoordinator);
    Area::where('slug', 'mirpur')->update(['coordinator_id' => $coordinator->id]);
    $own = Requirement::factory()->create();
    $other = Requirement::factory()->create(['area_id' => areaId('gulshan')]);

    $this->actingAs($coordinator)->getJson('/api/v1/admin/requirements')->assertJsonPath('open', 1);
    $this->getJson("/api/v1/admin/requirements/{$own->id}")->assertOk();
    $this->getJson("/api/v1/admin/requirements/{$other->id}")->assertNotFound();
});

it('helps before posting and keeps a waitlist', function (): void {
    $mirpur = areaId('mirpur-10');
    $this->getJson("/api/v1/requirement-hints?area_id={$mirpur}")->assertOk()
        ->assertJsonPath('data', ['tutors' => 1, 'open' => true, 'salary_from_minor' => null, 'salary_to_minor' => null]);
    TutorProfile::factory()->count(4)->sequence(fn ($sequence) => [])->teaching('Physics', 8000)->in('mirpur')->create();
    $this->getJson("/api/v1/requirement-hints?area_id={$mirpur}")->assertJsonPath('data.tutors', 5)
        ->assertJsonPath('data.salary_from_minor', 800000);

    foreach ([1, 2] as $time) {
        $this->postJson('/api/v1/waitlist', ['area_id' => $mirpur, 'phone' => '01712345678'])->assertNoContent();
    }
    expect(AreaWaitlist::sole()->phone)->toBe('+8801712345678');
});
