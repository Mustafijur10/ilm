<?php

namespace Database\Factories;

use App\Domain\Classes\ClassSessions;
use App\Domain\Classes\Enums\Audience;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Enrolment;
use App\Models\TutorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An open classroom that meets every day at 18:00.
 *
 * @extends Factory<Classroom>
 */
class ClassroomFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'slug' => 'class-'.Str::lower(Str::random(10)),
            'tutor_profile_id' => TutorProfile::factory(),
            'category_id' => fn (): int => Category::query()->openSkills()->orderBy('id')->firstOrFail()->id,
            'title' => 'HSC Physics live batch',
            'about' => 'Two chapters a month, with a test every week.',
            'audience' => Audience::Mixed,
            'seats' => 20,
            'fee_minor' => 150000,
            'teacher_percent' => 90,
            'starts_on' => fn () => Enrolment::today()->subWeek(),
            'status' => ClassroomStatus::Live,
            'approved_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Classroom $classroom): void {
            $classroom->times()->createMany(array_map(fn (int $day): array => ['weekday' => $day, 'starts_at' => '18:00', 'minutes' => 60], range(0, 6)));

            if ($classroom->status === ClassroomStatus::Live) {
                app(ClassSessions::class)->plan($classroom);
            }
        });
    }
}
