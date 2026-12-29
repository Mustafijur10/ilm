<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Models\Area;
use App\Models\Placement;
use App\Models\Report;
use App\Models\Requirement;
use App\Models\Suspension;
use App\Models\TutorProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->sms = fakeSms();
    $this->travelTo('2027-03-01 06:00:00');
    Storage::fake('local');
    Area::where('slug', 'mirpur')->update(['is_live' => true]);
    $this->guardian = person(Role::Guardian, ['name' => 'Farhana Akter']);
    $this->tutor = TutorProfile::factory()->teaching('Physics', 6000)->in('mirpur-10')->free([6, 1, 3])
        ->create(['user_id' => person(Role::Tutor, ['name' => 'Nusrat Jahan', 'gender' => 'female'])->id]);
    $this->tutor->verifications()->create(['level' => 2, 'status' => 'approved']);
    $this->requirement = Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $this->guardian->id, 'status' => 'shortlisted']);
    $this->application = $this->requirement->applications()->create(['tutor_profile_id' => $this->tutor->id, 'status' => 'shortlisted', 'source' => 'tutor']);
    $this->staff = person(Role::Operations);
    $this->report = fn (string $type = 'safety') => $this->actingAs($this->guardian)->postJson('/api/v1/reports', [
        'type' => $type, 'details' => 'Sent personal messages to my child.', 'person' => "application:{$this->application->id}",
    ])->assertCreated();
});

it('stops the contact at once when a family reports a danger', function (): void {
    $this->actingAs($this->guardian)->getJson('/api/v1/reports')->assertJsonPath('data.people.0.name', 'Nusrat Jahan');
    ($this->report)()->assertJsonPath('data.reference', Report::first()->reference());

    $this->postJson("/api/v1/applications/{$this->application->id}/phone")->assertConflict()->assertJsonPath('code', 'contact_paused');
    $this->postJson("/api/v1/guardian/applications/{$this->application->id}/placement", ['starts_on' => '2027-03-02', 'salary_minor' => 600000])
        ->assertConflict()->assertJsonPath('code', 'contact_paused');
    $this->getJson("/api/v1/tutors/{$this->tutor->slug}")->assertNotFound();
    expect(collect($this->sms->messages)->pluck('to'))->toContain($this->staff->phone);

    $id = Report::value('id');
    $this->actingAs($this->staff)->getJson("/api/v1/admin/reports/{$id}")
        ->assertJsonPath('data.severity', 'high')->assertJsonPath('data.about_account.contact_paused', true)->assertJsonPath('data.events.1.kind', 'paused');
    $this->postJson("/api/v1/admin/reports/{$id}/resolve", ['outcome' => 'no_action', 'answer' => 'We spoke to both of you.'])->assertNoContent();
    $this->getJson("/api/v1/tutors/{$this->tutor->slug}")->assertOk();
    $this->postJson("/api/v1/admin/reports/{$id}/resolve", ['outcome' => 'no_action', 'answer' => 'Again'])->assertConflict();
    $this->actingAs($this->guardian)->getJson('/api/v1/reports')->assertJsonPath('data.sent.0.answer', 'We spoke to both of you.');
});

it('does not let a stranger pause a tutor', function (): void {
    $stranger = person(Role::Guardian);
    $this->actingAs($stranger)->getJson('/api/v1/reports')->assertJsonPath('data.people', []);
    $this->postJson('/api/v1/reports', ['type' => 'safety', 'details' => 'I do not like this person.', 'tutor' => $this->tutor->slug, 'person' => "application:{$this->application->id}"])
        ->assertCreated();
    $report = Report::sole();
    expect($report->about_user_id)->toBe($this->tutor->user_id)->and($report->paused_contact)->toBeFalse();
    $this->getJson("/api/v1/tutors/{$this->tutor->slug}")->assertOk();
});

it('takes reports from visitors, with private pictures', function (): void {
    $this->postJson('/api/v1/reports', ['type' => 'advance_fee', 'details' => 'Someone asked me for money.'])->assertJsonValidationErrors(['name', 'phone']);
    $this->post('/api/v1/reports', [
        'type' => 'advance_fee', 'details' => 'Someone asked me for money.', 'name' => 'Karim', 'phone' => '01712345678', 'about' => 'A man on Facebook',
        'files' => [UploadedFile::fake()->image('screen.png', 600, 3000)],
    ])->assertCreated();
    $report = Report::with('files')->sole();
    [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($report->files[0]->path));
    expect([$width, $height])->toBe([400, 2000]);

    $this->getJson("/api/v1/admin/reports/files/{$report->files[0]->id}")->assertUnauthorized();
    $this->actingAs(person(Role::AreaCoordinator))->getJson("/api/v1/admin/reports/files/{$report->files[0]->id}")->assertForbidden();
    $this->actingAs($this->staff)->get("/api/v1/admin/reports/files/{$report->files[0]->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->getJson("/api/v1/admin/reports/{$report->id}/contacts")->assertJsonPath('data.reporter', '+8801712345678');
    $this->assertDatabaseHas('audit_logs', ['action' => 'report.contacts_viewed']);
});

it('suspends the reported person and opens the account again', function (): void {
    ($this->report)('fake_profile');
    $id = Report::value('id');
    $this->actingAs($this->staff)->postJson("/api/v1/admin/reports/{$id}/notes", ['kind' => 'called', 'note' => 'The certificate is fake.'])->assertCreated();
    $this->postJson("/api/v1/admin/reports/{$id}/severity", ['severity' => 'high'])->assertNoContent();
    $this->postJson("/api/v1/admin/reports/{$id}/pause", ['paused' => true])->assertNoContent();
    $this->postJson("/api/v1/admin/reports/{$id}/suspend", ['reason' => 'Fake certificate'])->assertNoContent();
    $this->postJson("/api/v1/admin/reports/{$id}/suspend", ['reason' => 'Fake certificate'])->assertConflict();
    expect($this->tutor->user->refresh()->status)->toBe(AccountStatus::Suspended)->and(Suspension::sole()->report_id)->toBe($id);

    $this->actingAs($this->tutor->user)->getJson('/api/v1/tutor/profile')->assertForbidden();
    $this->actingAs($this->staff)->getJson('/api/v1/admin/suspensions')->assertJsonPath('data.0.reason', 'Fake certificate');
    $this->deleteJson("/api/v1/admin/suspensions/{$this->tutor->user_id}")->assertNoContent();
    expect($this->tutor->user->refresh()->status)->toBe(AccountStatus::Active)->and(Suspension::sole()->ended_at)->not->toBeNull();
});

it('never suspends staff', function (): void {
    $report = Report::create([
        'reporter_name' => 'X', 'reporter_phone' => '+8801712345678', 'about_user_id' => person(Role::Finance)->id, 'type' => 'other',
        'severity' => 'low', 'details' => 'About a colleague', 'due_at' => now(),
    ]);
    $this->actingAs($this->staff)->postJson("/api/v1/admin/reports/{$report->id}/suspend", ['reason' => 'x'])->assertForbidden();
});

it('measures how fast reports are answered', function (): void {
    Placement::factory()->create(['requirement_id' => $this->requirement->id, 'application_id' => $this->application->id, 'tutor_profile_id' => $this->tutor->id, 'starts_on' => '2027-02-20']);
    ($this->report)();
    ($this->report)('fee_dispute');
    $this->travel(6)->hours();
    $this->actingAs($this->staff)->postJson('/api/v1/admin/reports/'.Report::min('id').'/resolve', ['outcome' => 'settled', 'answer' => 'Done.']);
    $this->travel(20)->hours();
    $this->getJson('/api/v1/admin/reports')->assertJsonPath('stats.open', 1)->assertJsonPath('stats.on_time_percent', 100)
        ->assertJsonPath('stats.average_hours', 6)->assertJsonPath('data.0.late', true);
});

it('gives each member of staff the numbers of their own work', function (): void {
    Placement::factory()->create(['requirement_id' => $this->requirement->id, 'application_id' => $this->application->id, 'tutor_profile_id' => $this->tutor->id, 'starts_on' => '2027-02-20']);
    $this->requirement->update(['published_at' => '2027-02-10 06:00:00']);
    ($this->report)('missed_classes');

    $this->actingAs(person(Role::SuperAdmin))->getJson('/api/v1/admin/dashboard?range=30d')->assertOk()
        ->assertJsonPath('data.kpis.started.value', 1)->assertJsonPath('data.kpis.conversion.value', 100)
        ->assertJsonPath('data.kpis.tutors.value', 1)->assertJsonPath('data.kpis.tutors.female_percent', 100)
        ->assertJsonPath('data.kpis.revenue.value', 0)->assertJsonPath('data.attention.reports.count', 1);
    $mirpur = collect($this->getJson('/api/v1/admin/dashboard')->json('data.areas'))->firstWhere('is_live', true);
    expect($mirpur['started'])->toBe(1)->and($mirpur['tutors'])->toBe(1);

    $finance = $this->actingAs(person(Role::Finance))->getJson('/api/v1/admin/dashboard')->assertOk()->json('data');
    expect(array_keys($finance['kpis']))->toBe(['revenue'])->and($finance['areas'])->toBeNull()->and($finance['attention'])->toBe([]);
    $this->actingAs($this->guardian)->getJson('/api/v1/admin/dashboard')->assertForbidden();
});
