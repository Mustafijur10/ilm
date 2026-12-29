<?php

namespace Database\Factories;

use App\Domain\Accounts\Enums\Role;
use App\Models\Area;
use App\Models\Category;
use App\Models\ClassLevel;
use App\Models\Curriculum;
use App\Models\TutorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A verified tutor whom everyone can find.
 *
 * @extends Factory<TutorProfile>
 */
class TutorProfileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withRole(Role::Tutor),
            'slug' => 'tutor-'.Str::lower(Str::random(10)),
            'about' => 'I teach step by step, with a short test every week.',
            'institution' => 'University of Dhaka',
            'experience_years' => 3,
            'teach_mode' => 'home',
            'level' => 2,
        ];
    }

    /**
     * @param  list<string>  $classes
     * @param  list<string>  $curricula
     */
    public function teaching(string $skill, ?int $salary = null, array $classes = [], array $curricula = []): static
    {
        return $this->afterCreating(function (TutorProfile $tutor) use ($skill, $salary, $classes, $curricula): void {
            $subject = $tutor->subjects()->create([
                'category_id' => Category::where('kind', Category::SKILL)->where('name_en', $skill)->firstOrFail()->id,
                'salary_minor' => $salary === null ? null : $salary * 100,
            ]);
            $subject->classLevels()->sync(ClassLevel::whereIn('name_en', $classes)->pluck('id'));
            $subject->curricula()->sync(Curriculum::whereIn('name_en', $curricula)->pluck('id'));
        });
    }

    /** @param list<int> $days */
    public function free(array $days, string $slot = 'evening'): static
    {
        return $this->afterCreating(fn (TutorProfile $tutor) => $tutor->availability()->createMany(
            array_map(fn (int $day): array => ['weekday' => $day, 'slot' => $slot], $days),
        ));
    }

    public function in(string ...$areas): static
    {
        return $this->afterCreating(fn (TutorProfile $tutor) => $tutor->areas()->sync(Area::whereIn('slug', $areas)->pluck('id')));
    }
}
