<?php

namespace App\Domain\Catalog;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Settings\Settings;
use App\Models\Area;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** An area may open once it has enough verified tutors, enough of them female. */
final readonly class AreaGate
{
    public function __construct(private Settings $settings) {}

    /**
     * Counts each tutor once per area, including the areas inside it.
     *
     * @param  Collection<int, Area>  $areas  Every area.
     * @return array<int, array{tutors: int, female_percent: int|null, passes: bool}>
     */
    public function stats(Collection $areas): array
    {
        $tutors = DB::table('area_tutor_profile')
            ->join('tutor_profiles', 'tutor_profiles.id', '=', 'area_tutor_profile.tutor_profile_id')
            ->join('users', 'users.id', '=', 'tutor_profiles.user_id')
            ->where('users.status', AccountStatus::Active->value)
            ->where('tutor_profiles.level', '>=', 2)
            ->get(['area_tutor_profile.area_id', 'users.id', 'users.gender'])
            ->groupBy('area_id');
        $inside = $areas->groupBy('parent_id');

        $collect = function (Area $area) use (&$collect, $tutors, $inside): Collection {
            return ($inside[$area->id] ?? collect())
                ->flatMap(fn (Area $child) => $collect($child))
                ->merge($tutors[$area->id] ?? []);
        };

        return $areas->mapWithKeys(function (Area $area) use ($collect): array {
            $people = $collect($area)->unique('id');
            $count = $people->count();
            $female = $count === 0 ? null : intdiv(100 * $people->where('gender', 'female')->count(), $count);

            return [$area->id => [
                'tutors' => $count,
                'female_percent' => $female,
                'passes' => $count >= $this->settings->get('areas.min_tutors')
                    && ($female ?? 0) >= $this->settings->get('areas.min_female_percent'),
            ]];
        })->all();
    }

    public function passes(Area $area): bool
    {
        return $this->stats(Area::all())[$area->id]['passes'];
    }
}
