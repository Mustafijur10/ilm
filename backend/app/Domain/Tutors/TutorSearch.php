<?php

namespace App\Domain\Tutors;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Models\Area;
use App\Models\Category;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds verified tutors for the public website.
 *
 * Every tutor that fits is scored in memory before one page is loaded. That is
 * quick for some thousands of tutors; beyond that, use a search engine.
 *
 * @phpstan-type Filters array{
 *     q?: string|null, class_id?: int|null, curriculum_ids?: list<int>|null, gender?: string|null,
 *     salary_min_minor?: int|null, salary_max_minor?: int|null, mode?: string|null, level?: int|null,
 *     days?: list<int>|null, sort?: string|null
 * }
 */
final class TutorSearch
{
    public const array SORTS = ['match', 'nearest', 'salary', 'rating'];

    public const int PER_PAGE = 12;

    /** The level of an ID check. Nobody is public before it. */
    public const int MIN_LEVEL = 2;

    /**
     * People whom everyone may see.
     *
     * @return Builder<TutorProfile>
     */
    public static function visible(): Builder
    {
        return TutorProfile::query()
            ->where('level', '>=', self::MIN_LEVEL)
            ->whereNotNull('teach_mode')
            ->whereNull('fees_paused_at')
            ->whereHas('subjects')
            ->whereHas('user', fn (Builder $user) => $user->where('status', AccountStatus::Active)->whereNull('contact_paused_at'));
    }

    /**
     * @param  Filters  $filters
     * @param  Collection<int, Area>  $areas  Any of these. Empty means everywhere.
     * @return LengthAwarePaginator<int, array{tutor: TutorProfile, match: int|null, subject_ids: list<int>, area_ids: list<int>}>
     */
    public function find(array $filters, Collection $areas, int $page): LengthAwarePaginator
    {
        $mode = $filters['mode'] ?? null;
        $areas = $mode === 'online' ? collect() : $areas;
        $skills = $this->skills($filters['q'] ?? null);
        $exact = $areas->isEmpty() ? [] : Area::withInside($areas->pluck('id'));
        // Someone who teaches in all of Mirpur also teaches in Mirpur 10.
        $near = [...$exact, ...$areas->where('kind', Area::SUB_AREA)->pluck('parent_id')->all()];

        $found = $this->filtered($filters, $skills)
            ->when($areas->isNotEmpty(), fn (Builder $query) => $query->where(
                fn (Builder $either) => $either
                    ->where(fn (Builder $home) => $this->teachesHomeIn($home, $near))
                    ->when($mode !== 'home', fn (Builder $also) => $also
                        ->orWhereIn('teach_mode', ['online', 'both'])),
            ))
            ->get(['id', 'teach_mode', 'level', 'experience_years', 'rating', 'review_count']);

        $ids = $found->modelKeys();
        $subjects = TutorSubject::query()->whereIn('tutor_profile_id', $ids)
            ->tap(fn (Builder $query) => $this->subjectFits($query, $filters, $skills))
            ->get()->groupBy('tutor_profile_id');
        $places = $areas->isEmpty() ? collect() : DB::table('area_tutor_profile')
            ->whereIn('tutor_profile_id', $ids)->whereIn('area_id', $near)
            ->get()->groupBy('tutor_profile_id');
        $days = $filters['days'] ?? [];
        $freeDays = $days === [] ? collect() : DB::table('tutor_availability')
            ->whereIn('tutor_profile_id', $ids)->whereIn('weekday', $days)
            ->groupBy('tutor_profile_id')->selectRaw('tutor_profile_id, count(distinct weekday) as total')
            ->pluck('total', 'tutor_profile_id');
        $hasBudget = isset($filters['salary_min_minor']) || isset($filters['salary_max_minor']);

        $rows = $found->map(function (TutorProfile $tutor) use ($areas, $exact, $skills, $subjects, $places, $days, $freeDays, $hasBudget): array {
            $fitting = $subjects[$tutor->id];
            $placeIds = $tutor->teachesInHomes() ? ($places[$tutor->id] ?? collect())->pluck('area_id')->all() : [];
            $location = match (true) {
                $areas->isEmpty() => null,
                array_intersect($placeIds, $exact) !== [] => 1.0,
                $placeIds !== [] => 0.7,
                default => 0.4,
            };

            return [
                'id' => $tutor->id,
                'subject_ids' => $fitting->pluck('id')->all(),
                'area_ids' => $placeIds,
                'location' => $location ?? 0.0,
                'salary' => $fitting->min('salary_minor') ?? PHP_INT_MAX,
                'rating' => [$tutor->rating ?? 0, $tutor->review_count],
                'strength' => [$tutor->level, $tutor->experience_years ?? 0],
                'match' => MatchScore::percent([
                    'subject' => $skills === null ? null : $fitting->max(fn (TutorSubject $subject): float => $skills[$subject->category_id]),
                    'location' => $location,
                    'time' => $days === [] ? null : ($freeDays[$tutor->id] ?? 0) / count($days),
                    'budget' => $hasBudget ? 1.0 : null,
                    ...MatchScore::strength($tutor),
                ]),
            ];
        })->sort(fn (array $a, array $b): int => match ($filters['sort'] ?? 'match') {
            'salary' => $a['salary'] <=> $b['salary'],
            'rating' => $b['rating'] <=> $a['rating'],
            'nearest' => $b['location'] <=> $a['location'],
            default => 0,
        } ?: $b['match'] <=> $a['match'] ?: $b['strength'] <=> $a['strength'] ?: $a['id'] <=> $b['id']);

        $shown = $rows->forPage($page, self::PER_PAGE);
        $tutors = TutorProfile::with(['user:id,name,gender', 'areas', 'subjects.category', 'subjects.classLevels'])
            ->findMany($shown->pluck('id'))->keyBy('id');

        return new LengthAwarePaginator(
            $shown->map(fn (array $row): array => [
                'tutor' => $tutors[$row['id']],
                ...array_intersect_key($row, array_flip(['match', 'subject_ids', 'area_ids'])),
            ])->values(),
            $rows->count(),
            self::PER_PAGE,
            $page,
        );
    }

    /**
     * How many tutors teach at home in each part of an area, with the other filters applied.
     *
     * @param  Filters  $filters
     * @param  Collection<int, Area>  $parts  Sub-areas of one area.
     * @return array<int, int>
     */
    public function countIn(array $filters, Collection $parts): array
    {
        if ($parts->isEmpty()) {
            return [];
        }

        $whole = $parts->first()->parent_id;
        $tutors = $this->filtered([...$filters, 'mode' => 'home'], $this->skills($filters['q'] ?? null))->select('tutor_profiles.id');
        $links = DB::table('area_tutor_profile')->whereIn('tutor_profile_id', $tutors->toBase())
            ->whereIn('area_id', [$whole, ...$parts->pluck('id')])
            ->get()->groupBy('area_id');
        $everywhere = ($links[$whole] ?? collect())->pluck('tutor_profile_id');

        return $parts->mapWithKeys(fn (Area $part): array => [
            $part->id => $everywhere->merge(($links[$part->id] ?? collect())->pluck('tutor_profile_id'))->unique()->count(),
        ])->all();
    }

    /**
     * Everything except the area.
     *
     * @param  Filters  $filters
     * @param  array<int, float>|null  $skills
     * @return Builder<TutorProfile>
     */
    private function filtered(array $filters, ?array $skills): Builder
    {
        return self::visible()
            ->whereHas('subjects', fn (Builder $subject) => $this->subjectFits($subject, $filters, $skills))
            ->when($filters['gender'] ?? null, fn (Builder $query, string $gender) => $query
                ->whereHas('user', fn (Builder $user) => $user->where('gender', $gender)))
            ->when($filters['mode'] ?? null, fn (Builder $query, string $mode) => $query->whereIn('teach_mode', [$mode, 'both']))
            ->when($filters['level'] ?? null, fn (Builder $query, int $level) => $query->where('level', '>=', $level))
            ->when($filters['days'] ?? null, fn (Builder $query, array $days) => $query
                ->whereHas('availability', fn (Builder $free) => $free->whereIn('weekday', $days)));
    }

    /**
     * One subject has to fit everything: physics for class 9 at this salary.
     *
     * @param  Builder<TutorSubject>  $query
     * @param  Filters  $filters
     * @param  array<int, float>|null  $skills
     */
    private function subjectFits(Builder $query, array $filters, ?array $skills): void
    {
        $query
            ->when($skills !== null, fn (Builder $q) => $q->whereIn('category_id', array_keys($skills)))
            ->when($filters['class_id'] ?? null, fn (Builder $q, int $id) => $q
                ->whereHas('classLevels', fn (Builder $class) => $class->whereKey($id)))
            ->when($filters['curriculum_ids'] ?? null, fn (Builder $q, array $ids) => $q
                ->whereHas('curricula', fn (Builder $curriculum) => $curriculum->whereKey($ids)))
            ->when($filters['salary_min_minor'] ?? null, fn (Builder $q, int $least) => $q->where('salary_minor', '>=', $least))
            ->when($filters['salary_max_minor'] ?? null, fn (Builder $q, int $most) => $q->where('salary_minor', '<=', $most));
    }

    /**
     * @param  Builder<TutorProfile>  $query
     * @param  list<int>  $areaIds
     */
    private function teachesHomeIn(Builder $query, array $areaIds): void
    {
        $query->whereIn('teach_mode', ['home', 'both'])
            ->whereHas('areas', fn (Builder $area) => $area->whereIn('areas.id', $areaIds));
    }

    /**
     * Skills whose own name, or the name of their group, contains the words.
     *
     * @return array<int, float>|null Skill id and how well it fits; null when nothing was asked.
     */
    private function skills(?string $words): ?array
    {
        $words = trim((string) $words);

        if ($words === '') {
            return null;
        }

        $like = '%'.addcslashes($words, '%_\\').'%';
        $named = fn (Builder $query) => $query->where(fn (Builder $name) => $name
            ->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like));

        return Category::query()->where('kind', Category::SKILL)
            ->where(fn (Builder $either) => $either
                ->where($named)
                ->orWhereHas('parent', fn (Builder $sub) => $sub->where($named)->orWhereHas('parent', $named)))
            ->get()
            ->mapWithKeys(fn (Category $skill): array => [$skill->id => match (true) {
                in_array(mb_strtolower($words), [mb_strtolower($skill->name_en), mb_strtolower($skill->name_bn)], true) => 1.0,
                mb_stripos($skill->name_en, $words) !== false, mb_stripos($skill->name_bn, $words) !== false => 0.85,
                default => 0.6,
            }])->all();
    }
}
