<?php

namespace Database\Factories;

use App\Domain\Accounts\Enums\Role;
use App\Models\Consultant;
use App\Models\ConsultCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A verified expert who can be booked every day from 8 AM to 10 PM.
 *
 * @extends Factory<Consultant>
 */
class ConsultantFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withRole(Role::Consultant)->state(['gender' => 'female']),
            'slug' => 'expert-'.Str::lower(Str::random(10)),
            'consult_category_id' => fn () => ConsultCategory::where('slug', 'career')->value('id') ?? ConsultCategory::create([
                'slug' => 'career', 'name_en' => 'Study & career guidance', 'name_bn' => 'পড়াশোনা ও ক্যারিয়ার', 'commission_percent' => 15,
            ])->id,
            'title' => 'Education consultant', 'focus' => 'Study plans and group choice', 'about' => 'Twelve years of advising students and parents.',
            'languages' => ['bn', 'en'], 'modes' => Consultant::MODES, 'fee_minor' => 100000, 'minutes' => 45, 'status' => 'verified', 'verified_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Consultant $consultant): void {
            $consultant->times()->createMany(array_map(fn (int $day): array => ['weekday' => $day, 'starts_at' => '08:00', 'ends_at' => '22:00'], range(0, 6)));
        });
    }
}
