<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\MyData;
use App\Models\Classroom;
use App\Models\ContactMessage;
use App\Models\Enrolment;
use App\Models\MessageLog;
use App\Models\Note;
use App\Models\Placement;
use App\Models\Requirement;
use App\Models\Review;
use App\Models\Submission;
use App\Models\TutorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    fakeSms();
    Storage::fake('local');
    Storage::fake('public');
});

function endedPlacement(User $guardian, User $tutor): Placement
{
    return Placement::factory()->create([
        'requirement_id' => Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $guardian->id, 'status' => 'started', 'landmark' => 'Beside the lake'])->id,
        'tutor_profile_id' => TutorProfile::firstWhere('user_id', $tutor->id) ?? TutorProfile::factory()->create(['user_id' => $tutor->id])->id,
        'status' => 'ended', 'fee_status' => 'paid', 'ended_on' => '2026-12-01',
    ]);
}

it('gives people a copy of their own data only', function (): void {
    [$guardian, $other] = User::factory()->withRole(Role::Guardian)->count(2)->create();
    Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $guardian->id, 'landmark' => 'Beside the lake']);
    Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $other->id, 'landmark' => 'Behind the market']);

    $answer = $this->actingAs($guardian)->get('/api/v1/auth/my-data')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="ilm-my-data.json"')
        ->assertJsonPath('account.phone', $guardian->phone)->assertJsonCount(1, 'requirements');
    expect($answer->getContent())->toContain('Beside the lake')->not->toContain('Behind the market')->not->toContain($other->phone)->not->toContain('password');
});

it('takes the person out and keeps what the law asks for', function (): void {
    $guardian = User::factory()->withRole(Role::Guardian)->create(['name' => 'Farhana Akter', 'email' => 'farhana@example.com']);
    $tutor = User::factory()->withRole(Role::Tutor)->create();
    $placement = endedPlacement($guardian, $tutor);
    $review = Review::create(['placement_id' => $placement->id, 'tutor_profile_id' => $placement->tutor_profile_id, 'guardian_id' => $guardian->id, 'rating' => 5, 'comment' => 'Good.']);
    MessageLog::create(['event' => 'x', 'channel' => 'sms', 'recipient' => $guardian->phone, 'status' => 'sent']);
    ContactMessage::create(['name' => 'Farhana Akter', 'phone' => $guardian->phone, 'role' => 'guardian', 'topic' => 'other', 'message' => 'Hello', 'locale' => 'en']);
    [$phone, $email] = [$guardian->phone, $guardian->email];

    $this->actingAs($guardian)->withCredentials();
    $this->postJson('/api/v1/auth/my-data/delete', ['password' => 'wrong'])->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/auth/my-data/delete', ['password' => 'password1'])->assertNoContent();

    $guardian->refresh();
    expect($guardian->status)->toBe(AccountStatus::Closed)->and($guardian->name)->toBe(MyData::NAME)
        ->and($guardian->email)->toBeNull()->and($placement->refresh()->guardian_id)->toBe($guardian->id)
        ->and($placement->requirement->landmark)->toBeNull()->and($review->refresh()->rating)->toBe(5)
        ->and(MessageLog::where('recipient', $phone)->exists())->toBeFalse()->and(ContactMessage::where('phone', $phone)->exists())->toBeFalse()
        ->and(User::findByLogin($phone))->toBeNull()->and(User::findByLogin($email))->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'account.closed', 'subject_id' => $guardian->id]);
});

it('waits until lessons, placements and money are settled', function (): void {
    $guardian = User::factory()->withRole(Role::Guardian)->create();
    $tutor = User::factory()->withRole(Role::Tutor)->create();
    $placement = endedPlacement($guardian, $tutor);
    $classroom = Classroom::factory()->create(['tutor_profile_id' => $placement->tutor_profile_id, 'status' => 'closed']);
    $student = User::factory()->withRole(Role::Student)->create();
    $seat = $classroom->enrolments()->create(['user_id' => $student->id, 'student_name' => 'Rafi Hasan', 'status' => 'active', 'joined_at' => now()]);
    $delete = fn (User $user) => $this->actingAs($user->refresh())->postJson('/api/v1/auth/my-data/delete', ['password' => 'password1']);

    $delete($student)->assertConflict()->assertJsonPath('code', 'close_lessons');
    $delete($tutor)->assertConflict()->assertJsonPath('code', 'close_lessons');
    $seat->update(['status' => 'ended']);
    $placement->update(['fee_status' => 'due']);
    $delete($tutor)->assertConflict()->assertJsonPath('code', 'close_placement');
    $placement->update(['fee_status' => 'paid', 'status' => 'active']);
    $delete($guardian)->assertConflict()->assertJsonPath('code', 'close_placement');
    $placement->update(['status' => 'ended']);
    expect($tutor->refresh()->status)->toBe(AccountStatus::Active);
    $delete($tutor)->assertNoContent();
});

it('deletes files of tutors and work of students', function (): void {
    $tutor = User::factory()->withRole(Role::Tutor)->create();
    $profile = TutorProfile::factory()->create(['user_id' => $tutor->id, 'photo' => 'me.jpg', 'about' => 'I teach']);
    $verification = $profile->verifications()->firstOrCreate(['level' => 2], ['status' => 'approved']);
    $verification->documents()->create(['kind' => 'nid_front', 'path' => 'verification/nid.jpg', 'original_name' => 'nid.jpg', 'mime' => 'image/jpeg', 'size' => 1]);
    Storage::disk('local')->put('verification/nid.jpg', 'x');
    Storage::disk('local')->put('work/a.pdf', 'x');
    Storage::disk('public')->put('photos/me.jpg', 'x');

    $student = User::factory()->withRole(Role::Student)->create();
    $classroom = Classroom::factory()->create();
    $seats = collect(['Rafi', 'Mim'])->map(fn (string $name) => $classroom->enrolments()->create(['user_id' => $student->id, 'student_name' => $name, 'status' => 'ended']));
    $work = $classroom->assignments()->create(['title' => 'Lab', 'due_at' => now()]);
    Submission::create(['assignment_id' => $work->id, 'enrolment_id' => $seats[0]->id, 'text' => 'My answer', 'path' => 'work/a.pdf', 'mime' => 'application/pdf', 'submitted_at' => now()]);
    Note::create(['user_id' => $student->id, 'title' => 'Mine']);

    foreach ([$tutor, $student] as $user) {
        $this->actingAs($user)->postJson('/api/v1/auth/my-data/delete', ['password' => 'password1'])->assertNoContent();
    }

    expect(Storage::disk('local')->allFiles())->toBe([])->and(Storage::disk('public')->allFiles())->toBe([])
        ->and($profile->refresh()->only(['photo', 'about', 'level']))->toBe(['photo' => null, 'about' => null, 'level' => 1])
        ->and($profile->verifications()->exists())->toBeFalse()->and(Note::exists())->toBeFalse()
        ->and(Submission::first()->text)->toBeNull()
        ->and(Enrolment::where('user_id', $student->id)->where('student_name', 'like', MyData::NAME.'%')->count())->toBe(2);
});

it('is not for staff', function (): void {
    $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create());
    $this->getJson('/api/v1/auth/my-data')->assertForbidden();
    $this->postJson('/api/v1/auth/my-data/delete', ['password' => 'password1'])->assertForbidden();
});
