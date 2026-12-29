<?php

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Tutors\TutorSearch;
use App\Models\ClassLevel;
use App\Models\Curriculum;
use App\Models\TutorProfile;
use Illuminate\Testing\TestResponse;

/** @return list<string> */
function names(TestResponse $response): array
{
    return $response->assertOk()->json('data.*.name');
}

beforeEach(function (): void {
    $make = fn (string $name, array $profile, string $gender = 'female') => TutorProfile::factory()->state([
        ...$profile, 'user_id' => person(Role::Tutor, ['name' => $name, 'gender' => $gender])->id,
    ]);
    $this->nusrat = $make('Nusrat', ['level' => 4, 'experience_years' => 5, 'teach_mode' => 'both'])
        ->teaching('Physics', 6000, ['Class 9', 'Class 10'], ['NCTB Bangla version'])
        ->teaching('Chemistry', 9000, ['Class 11'], ['NCTB English version'])
        ->in('mirpur-10', 'kazipara')->free([6, 1])->create();
    $this->rafiul = $make('Rafiul', ['level' => 3, 'experience_years' => 2], 'male')
        ->teaching('Physics', 4000, ['Class 9'], ['NCTB English version'])
        ->in('mirpur')->free([1, 3])->create();
    $this->tasnim = $make('Tasnim', ['experience_years' => 1, 'teach_mode' => 'online'])
        ->teaching('Tajweed', 3000)->teaching('Physics', null, ['Class 9'])->free([5])->create();
});

it('finds tutors with every filter', function (string $query, array $expected): void {
    $query = strtr($query, [
        ':class9' => ClassLevel::where('slug', 'class-9')->value('id'),
        ':class11' => ClassLevel::where('slug', 'class-11')->value('id'),
        ':english' => Curriculum::where('slug', 'nctb-english-version')->value('id'),
    ]);

    expect(names($this->getJson("/api/v1/{$query}")))->toEqualCanonicalizing($expected);
})->with([
    'everyone' => ['tutors', ['Nusrat', 'Rafiul', 'Tasnim']],
    'subject' => ['tutors?q=chemistry', ['Nusrat']],
    'subject in Bangla' => ['tutors?q=তাজবিদ', ['Tasnim']],
    'a group of subjects' => ['tutors?q=quran', ['Tasnim']],
    'unknown subject' => ['tutors?q=swimming', []],
    'percent sign is only text' => ['tutors?q=%25', []],
    'class' => ['tutors?class_id=:class11', ['Nusrat']],
    'curriculum' => ['tutors?curriculum_ids[]=:english', ['Nusrat', 'Rafiul']],
    'gender' => ['tutors?gender=male', ['Rafiul']],
    'salary range' => ['tutors?salary_min_minor=500000&salary_max_minor=700000', ['Nusrat']],
    'unknown salary does not fit a range' => ['tutors?q=physics&salary_max_minor=700000', ['Nusrat', 'Rafiul']],
    'home' => ['tutors?mode=home', ['Nusrat', 'Rafiul']],
    'online' => ['tutors?mode=online', ['Nusrat', 'Tasnim']],
    'level' => ['tutors?level=3', ['Nusrat', 'Rafiul']],
    'days' => ['tutors?days[]=3&days[]=5', ['Rafiul', 'Tasnim']],
    'one subject must fit everything' => ['tutors?q=chemistry&class_id=:class9', []],
    'city' => ['areas/dhaka/tutors?mode=home', ['Nusrat', 'Rafiul']],
    'area with online tutors' => ['areas/mirpur/tutors', ['Nusrat', 'Rafiul', 'Tasnim']],
    'area at home only' => ['areas/mirpur/tutors?mode=home', ['Nusrat', 'Rafiul']],
    'sub-area, also for those who teach in the whole area' => ['areas/pallabi/tutors?mode=home', ['Rafiul']],
    'parts of an area' => ['areas/mirpur/tutors?mode=home&parts[]=kazipara&parts[]=pallabi', ['Nusrat', 'Rafiul']],
    'an area nobody visits' => ['areas/gulshan/tutors?mode=home', []],
]);

it('sorts by match, distance and salary', function (): void {
    $url = '/api/v1/areas/mirpur-10/tutors?q=physics';

    expect(names($this->getJson($url)))->toBe(['Nusrat', 'Rafiul', 'Tasnim'])
        ->and(names($this->getJson("{$url}&sort=nearest")))->toBe(['Nusrat', 'Rafiul', 'Tasnim'])
        ->and(names($this->getJson("{$url}&sort=salary")))->toBe(['Rafiul', 'Nusrat', 'Tasnim']);
});

it('explains the fit and shows the price of the subject asked for', function (): void {
    $this->getJson('/api/v1/areas/kazipara/tutors?q=chemistry')
        ->assertJsonPath('data.0.salary_minor', 900000)
        ->assertJsonPath('data.0.subjects.0', 'Chemistry')
        ->assertJsonPath('data.0.areas.0', 'Kazipara')
        // Subject 25, location 20, level 7.5 of 10, experience 10 of 10.
        ->assertJsonPath('data.0.match', 96)
        ->assertJsonPath('area.name', 'Kazipara');
    $this->getJson('/api/v1/tutors')->assertJsonPath('data.0.match', null)->assertJsonPath('area', null);
});

it('counts the home tutors of each part, whichever parts are ticked', function (): void {
    $parts = $this->getJson('/api/v1/areas/mirpur/tutors?q=physics&parts[]=pallabi')->assertOk()->json('parts');

    expect(array_column($parts, 'tutors', 'slug'))->toMatchArray(['mirpur-10' => 2, 'kazipara' => 2, 'pallabi' => 1]);
});

it('shows pages of tutors', function (): void {
    TutorProfile::factory()->count(TutorSearch::PER_PAGE)->teaching('Physics')->create();

    $this->getJson('/api/v1/tutors?page=2')->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('meta', ['current_page' => 2, 'last_page' => 2, 'total' => TutorSearch::PER_PAGE + 3]);
});

it('hides tutors who are not verified, not active or not finished', function (array $profile, AccountStatus $status): void {
    $this->nusrat->update($profile);
    $this->nusrat->user->update(['status' => $status]);

    expect(names($this->getJson('/api/v1/tutors')))->not->toContain('Nusrat');
    $this->getJson("/api/v1/tutors/{$this->nusrat->slug}")->assertNotFound();
})->with([
    'only the phone is verified' => [['level' => 1], AccountStatus::Active],
    'no teaching mode' => [['teach_mode' => null], AccountStatus::Active],
    'suspended' => [[], AccountStatus::Suspended],
    'waiting for approval' => [[], AccountStatus::PendingReview],
]);

it('shows a public profile in both languages', function (): void {
    $this->getJson("/api/v1/tutors/{$this->nusrat->slug}", ['Accept-Language' => 'bn'])->assertOk()
        ->assertJsonPath('data.name', 'Nusrat')
        ->assertJsonPath('data.city', 'ঢাকা')
        ->assertJsonPath('data.subject_rows.0', [
            'name' => 'পদার্থবিজ্ঞান', 'salary_minor' => 600000, 'classes' => ['শ্রেণি ৯', 'শ্রেণি ১০'], 'curricula' => ['এনসিটিবি বাংলা ভার্সন'],
        ])
        ->assertJsonCount(2, 'data.availability');
});

it('never tells visitors how to reach a tutor', function (): void {
    $this->nusrat->references()->create(['name' => 'Secret Reference', 'phone' => '+8801899999999', 'relation' => 'Teacher']);
    $user = $this->nusrat->user;

    foreach (['tutors', 'areas/mirpur/tutors', "tutors/{$this->nusrat->slug}", 'areas', 'subjects', 'pricing'] as $path) {
        $answer = $this->getJson("/api/v1/{$path}")->assertOk()->getContent();

        expect($answer)->not->toContain(substr($user->phone, 4))->not->toContain($user->email)
            ->not->toContain('Secret Reference')->not->toContain('1899999999')->not->toContain('"phone"');
    }
});

it('refuses filters that make no sense', function (): void {
    $this->getJson('/api/v1/tutors?gender=x&sort=x&days[]=9&level=1')->assertUnprocessable()
        ->assertJsonValidationErrors(['gender', 'sort', 'days.0', 'level']);
    $this->getJson('/api/v1/areas/atlantis/tutors')->assertNotFound();
});
