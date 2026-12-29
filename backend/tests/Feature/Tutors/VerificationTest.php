<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DocumentView;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->sms = fakeSms();
    Storage::fake('local');
    Storage::fake('public');
    $this->tutor = User::factory()->pending()->withRole(Role::Tutor)
        ->create(['name' => 'Nusrat Jahan', 'phone' => '+8801712345421', 'gender' => 'female', 'area_id' => areaId('mirpur-10')]);
});

function basics(array $changes = []): array
{
    return [
        'headline' => 'Physics and Chemistry tutor',
        'about' => 'Final-year Chemistry student. I teach concept-first with weekly practice tests.',
        'institution' => 'University of Dhaka', 'qualification' => 'BSc', 'experience_years' => 4,
        'teach_mode' => 'online', 'is_school_teacher' => false, 'declaration' => false,
        ...$changes,
    ];
}

function upload(int $level, string $kind, ?UploadedFile $file = null)
{
    return test()->post("/api/v1/tutor/verifications/{$level}/documents", [
        'kind' => $kind, 'file' => $file ?? UploadedFile::fake()->image('nid.jpg'),
    ], ['Accept' => 'application/json']);
}

/** Uploads and sends the ID documents as the tutor. */
function sendIdentity(User $tutor, string $mode = 'online'): void
{
    test()->actingAs($tutor);
    test()->putJson('/api/v1/tutor/profile', basics(['teach_mode' => $mode]))->assertNoContent();
    foreach (['nid_front', 'nid_back', 'selfie'] as $kind) {
        upload(2, $kind)->assertCreated();
    }
    test()->postJson('/api/v1/tutor/verifications/2/submit')->assertNoContent();
}

function decideLevel(User $tutor, int $level, array $data)
{
    return test()->postJson("/api/v1/admin/tutors/{$tutor->id}/verifications/{$level}/decision", $data);
}

const ID_CHECKS = ['name_matches', 'selfie_matches', 'video_call'];

it('gives the ID badge after staff approve, and logs every document view', function (): void {
    sendIdentity($this->tutor);
    $staff = person(Role::Operations);
    $this->actingAs($staff);

    $this->getJson('/api/v1/admin/tutors')->assertJsonPath('data.0.id', $this->tutor->id)->assertJsonPath('data.0.waiting_level', 2);
    $details = $this->getJson("/api/v1/admin/tutors/{$this->tutor->id}")->assertOk();
    $document = $details->json('data.verifications.0.documents.0.id');
    expect($details->content())->not->toContain('verifications/');

    $url = $this->postJson("/api/v1/admin/documents/{$document}/link")->json('data.url');
    expect(DocumentView::count())->toBe(0);
    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get($url)->assertOk();
    expect(DocumentView::where(['viewer_id' => $staff->id, 'document_id' => $document])->count())->toBe(2);

    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ['name_matches']])
        ->assertUnprocessable()->assertJsonPath('code', 'checks_incomplete');
    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ID_CHECKS])->assertNoContent();
    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ID_CHECKS])->assertConflict();

    expect($this->tutor->tutorProfile->fresh()->level)->toBe(2)
        ->and($this->sms->messages[0]['message'])->toContain('ID verified')
        ->and(AuditLog::where('action', 'verification.approved')->value('actor_id'))->toBe($staff->id);
});

it('keeps document links safe', function (): void {
    sendIdentity($this->tutor);
    $document = VerificationDocument::first()->id;
    $staff = person(Role::Operations);
    $url = $this->actingAs($staff)->postJson("/api/v1/admin/documents/{$document}/link")->json('data.url');

    // Another staff member, the tutor, a changed link, and a link that is too old.
    $this->actingAs(person(Role::SuperAdmin))->getJson($url)->assertForbidden();
    $this->actingAs($this->tutor)->getJson($url)->assertForbidden();
    $this->actingAs($staff)->getJson($url.'0')->assertForbidden();
    $this->getJson("/api/v1/documents/{$document}?viewer={$staff->id}")->assertForbidden();
    $this->travel(6)->minutes();
    $this->getJson($url)->assertForbidden();
    expect(DocumentView::count())->toBe(0);
});

it('is closed to people who may not see ID documents', function (Role $role): void {
    sendIdentity($this->tutor);
    $document = VerificationDocument::first()->id;
    $this->actingAs(person($role));

    $this->getJson('/api/v1/admin/tutors')->assertForbidden();
    $this->postJson("/api/v1/admin/documents/{$document}/link")->assertForbidden();
})->with([Role::Finance, Role::ContentEditor, Role::Guardian, Role::Tutor]);

it('shows coordinators only tutors who live or teach in their areas', function (): void {
    sendIdentity($this->tutor);
    $document = VerificationDocument::first()->id;
    $coordinator = person(Role::AreaCoordinator);
    Area::whereKey(areaId('uttara'))->update(['coordinator_id' => $coordinator->id]);

    $this->actingAs($coordinator)->getJson('/api/v1/admin/tutors')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/admin/tutors/{$this->tutor->id}")->assertNotFound();
    $this->postJson("/api/v1/admin/documents/{$document}/link")->assertNotFound();

    $this->tutor->tutorProfile->areas()->sync([areaId('uttara')]);
    $this->getJson("/api/v1/admin/tutors/{$this->tutor->id}")->assertOk();
});

it('needs every ID file, and a profile, before sending', function (): void {
    $this->actingAs($this->tutor);
    upload(2, 'nid_front')->assertCreated();
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertJsonPath('code', 'documents_incomplete');
    upload(2, 'nid_back');
    upload(2, 'selfie');
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertJsonPath('code', 'profile_incomplete');
    $this->putJson('/api/v1/tutor/profile', basics());
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertNoContent();

    // Closed while staff are looking at it.
    upload(2, 'selfie')->assertConflict()->assertJsonPath('code', 'verification_closed');
    $this->deleteJson('/api/v1/tutor/documents/'.VerificationDocument::first()->id)->assertConflict();
});

it('replaces a file and removes the old one from storage', function (): void {
    $this->actingAs($this->tutor);
    upload(2, 'nid_front');
    $old = VerificationDocument::sole()->path;
    upload(2, 'nid_front');

    Storage::disk('local')->assertMissing($old);
    Storage::disk('local')->assertExists(VerificationDocument::sole()->path);
});

it('refuses wrong files by their content', function (): void {
    $this->actingAs($this->tutor);

    // A real file: fake ones report their type from the name alone.
    $script = tempnam(sys_get_temp_dir(), 'ilm');
    file_put_contents($script, '<?php echo 1;');
    upload(2, 'nid_front', new UploadedFile($script, 'nid.jpg', 'image/jpeg', null, true))->assertJsonValidationErrors('file');
    upload(2, 'nid_front', UploadedFile::fake()->image('big.jpg')->size(11 * 1024))->assertJsonValidationErrors('file');
    upload(2, 'teaching_video')->assertJsonValidationErrors('kind');
    upload(5, 'nid_front')->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
    unlink($script);
});

it('lets a tutor upload again when asked, with the reason shown', function (): void {
    sendIdentity($this->tutor);
    $this->actingAs(person(Role::Operations));
    decideLevel($this->tutor, 2, ['decision' => 'reupload', 'checks' => []])->assertJsonValidationErrors('reason');
    decideLevel($this->tutor, 2, ['decision' => 'reupload', 'checks' => [], 'reason' => 'unclear', 'note' => 'staff only'])->assertNoContent();

    $mine = $this->actingAs($this->tutor)->getJson('/api/v1/tutor/verifications')->assertJsonPath('data.0.reason', 'unclear');
    expect($mine->content())->not->toContain('staff only');
    upload(2, 'nid_front')->assertCreated();
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertNoContent();
});

it('needs two called references before a home tutor gets the ID badge', function (): void {
    $this->actingAs($this->tutor);
    $this->putJson('/api/v1/tutor/profile', basics(['teach_mode' => 'home']));
    foreach (['nid_front', 'nid_back', 'selfie'] as $kind) {
        upload(2, $kind);
    }
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertJsonPath('code', 'references_needed');

    $this->postJson('/api/v1/tutor/references', ['name' => 'Me', 'phone' => '01712345421', 'relation' => 'Self'])->assertJsonValidationErrors('phone');
    foreach (['01811111111', '01822222222'] as $phone) {
        $this->postJson('/api/v1/tutor/references', ['name' => 'Teacher', 'phone' => $phone, 'relation' => 'Teacher'])->assertCreated();
    }
    $this->postJson('/api/v1/tutor/verifications/2/submit')->assertNoContent();

    $this->actingAs(person(Role::Operations));
    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ID_CHECKS])->assertJsonPath('code', 'references_not_called');
    foreach ($this->tutor->tutorProfile->references as $person) {
        $this->postJson("/api/v1/admin/tutors/{$this->tutor->id}/references/{$person->id}/called")->assertNoContent();
    }
    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ID_CHECKS])->assertNoContent();
});

it('does not let an online tutor skip the reference calls by switching later', function (): void {
    TutorProfile::for($this->tutor)->update(['teach_mode' => 'online', 'level' => 2]);

    $this->actingAs($this->tutor)->putJson('/api/v1/tutor/profile', basics(['teach_mode' => 'both']))
        ->assertConflict()->assertJsonPath('code', 'references_not_called');
});

it('raises the level only without gaps', function (): void {
    sendIdentity($this->tutor);
    upload(3, 'certificate')->assertCreated();
    $this->postJson('/api/v1/tutor/verifications/3/submit')->assertNoContent();
    $this->actingAs(person(Role::Operations));

    decideLevel($this->tutor, 3, ['decision' => 'approved', 'checks' => ['documents_genuine']])->assertNoContent();
    expect($this->tutor->tutorProfile->fresh()->level)->toBe(1);
    decideLevel($this->tutor, 2, ['decision' => 'approved', 'checks' => ID_CHECKS])->assertNoContent();
    expect($this->tutor->tutorProfile->fresh()->level)->toBe(3);
});

it('approves a tutor account only after the ID documents are sent', function (): void {
    $this->actingAs(person(Role::Operations));
    $address = "/api/v1/admin/approvals/{$this->tutor->id}/decision";
    $this->postJson($address, ['decision' => 'approved'])->assertConflict()->assertJsonPath('code', 'identity_documents_missing');

    sendIdentity($this->tutor);
    $this->actingAs(person(Role::Operations))->postJson($address, ['decision' => 'approved'])->assertOk();
    expect($this->tutor->fresh()->status)->toBe(AccountStatus::Active);
});

it('saves subjects, areas and free time', function (): void {
    $this->actingAs($this->tutor);
    $physics = Category::firstWhere('slug', 'physics')->id;
    $off = Category::firstWhere('slug', 'sports-fitness')->id;
    $level = $this->getJson('/api/v1/subjects')->json('data.class_levels.9.id');
    $row = ['category_id' => $physics, 'salary_minor' => 600000, 'class_level_ids' => [$level], 'curriculum_ids' => []];

    $this->putJson('/api/v1/tutor/subjects', ['subjects' => [$row]])->assertNoContent();
    $this->putJson('/api/v1/tutor/subjects', ['subjects' => [[...$row, 'category_id' => $off]]])->assertUnprocessable();
    $free = ['weekday' => 6, 'slot' => 'evening'];
    $this->putJson('/api/v1/tutor/schedule', ['area_ids' => [areaId('mirpur-10')], 'availability' => [$free, $free]])->assertNoContent();
    $this->putJson('/api/v1/tutor/schedule', ['area_ids' => [areaId('dhaka')], 'availability' => []])->assertUnprocessable();

    $this->getJson('/api/v1/tutor/profile')
        ->assertJsonPath('data.subjects.0.name', 'Physics')->assertJsonPath('data.subjects.0.class_levels.0.name', 'Class 9')
        ->assertJsonCount(1, 'data.availability')->assertJsonPath('data.steps.subjects', true)->assertJsonPath('data.completion_percent', 40);
});

it('keeps contact details out of the profile text', function (string $text): void {
    $this->actingAs($this->tutor)
        ->putJson('/api/v1/tutor/profile', basics(['about' => "I teach physics and chemistry to every class. {$text}"]))
        ->assertJsonValidationErrors('about');
})->with(['Call 01712-345678', 'কল করুন ০১৭১২৩৪৫৬৭৮', 'me@example.com', 'https://example.com']);

it('saves the photo as a new square image', function (): void {
    $this->actingAs($this->tutor);
    $this->post('/api/v1/tutor/photo', ['photo' => UploadedFile::fake()->image('me.png', 900, 600)], ['Accept' => 'application/json'])->assertNoContent();

    $url = $this->getJson('/api/v1/tutor/profile')->json('data.photo_url');
    $photo = $this->get($url)->assertOk()->streamedContent();
    expect(getimagesizefromstring($photo))->toMatchArray([0 => 512, 1 => 512, 'mime' => 'image/jpeg']);
    $this->post('/api/v1/tutor/photo', ['photo' => UploadedFile::fake()->image('s.png', 50, 50)], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('suspends and reopens a tutor', function (): void {
    $this->tutor->update(['status' => AccountStatus::Active]);
    $address = "/api/v1/admin/tutors/{$this->tutor->id}/suspension";

    $this->actingAs(person(Role::Finance))->postJson($address, ['suspended' => true, 'note' => 'x'])->assertForbidden();
    $this->actingAs(person(Role::Operations))->postJson($address, ['suspended' => true])->assertJsonValidationErrors('note');
    $this->postJson($address, ['suspended' => true, 'note' => 'Complaint'])->assertNoContent();
    $this->actingAs($this->tutor->fresh())->getJson('/api/v1/tutor/profile')->assertForbidden();
    $this->actingAs(person(Role::Operations))->postJson($address, ['suspended' => false])->assertNoContent();
    expect($this->tutor->fresh()->status)->toBe(AccountStatus::Active);
});

it('is only for tutors', function (): void {
    $this->actingAs(person(Role::Guardian))->getJson('/api/v1/tutor/profile')->assertForbidden();
});
