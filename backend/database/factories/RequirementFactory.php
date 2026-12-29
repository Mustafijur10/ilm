<?php

namespace Database\Factories;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Models\Area;
use App\Models\Category;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open home job in Mirpur 10 that tutors can see.
 *
 * @extends Factory<Requirement>
 */
class RequirementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'guardian_id' => User::factory()->withRole(Role::Guardian),
            'status' => RequirementStatus::Open,
            'student_gender' => 'female',
            'mode' => 'home',
            'area_id' => fn () => Area::where('slug', 'mirpur-10')->value('id'),
            'days' => [6, 1, 3],
            'slot' => 'evening',
            'salary_minor' => 600000,
            'relation' => 'mother',
            'published_at' => now(),
        ];
    }

    public function forSubjects(string ...$skills): static
    {
        return $this->afterCreating(fn (Requirement $requirement) => $requirement->subjects()
            ->sync(Category::where('kind', Category::SKILL)->whereIn('name_en', $skills)->pluck('id')));
    }
}
