<?php

namespace Database\Factories;

use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Models\Application;
use App\Models\Placement;
use App\Models\Requirement;
use App\Models\TutorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A tuition of ৳6,000 that started today.
 *
 * @extends Factory<Placement>
 */
class PlacementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'requirement_id' => Requirement::factory()->state(['status' => RequirementStatus::Started])->forSubjects('Physics'),
            'tutor_profile_id' => TutorProfile::factory(),
            'guardian_id' => fn (array $all): int => Requirement::findOrFail($all['requirement_id'])->guardian_id,
            'application_id' => fn (array $all): int => Application::create([
                'requirement_id' => $all['requirement_id'], 'tutor_profile_id' => $all['tutor_profile_id'],
                'status' => ApplicationStatus::Chosen, 'source' => 'tutor', 'match_percent' => 90,
            ])->id,
            'status' => PlacementStatus::Active,
            'salary_minor' => 600000,
            'starts_on' => fn () => Placement::today(),
            'rate_percent' => 25,
            'agreed_fee_minor' => 150000,
            'fee_minor' => 150000,
            'fee_status' => FeeStatus::Waiting,
            'rules' => ['due_days' => 7, 'reminder_days' => [25, 35, 40], 'pause_days' => 45, 'replacement_days' => 30],
        ];
    }

    public function startedDaysAgo(int $days): static
    {
        return $this->state(fn (): array => ['starts_on' => Placement::today()->subDays($days)]);
    }
}
