<?php

namespace App\Domain\Matching;

use App\Domain\Tutors\MatchScore;
use App\Domain\Tutors\TutorSearch;
use App\Models\Area;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Compares one requirement with tutors, using the weights in MatchScore. */
final class Matcher
{
    /** Extra percent for a tutor whom a guardian did not pay. */
    private const int PRIORITY = 10;

    public const array TUTOR_RELATIONS = ['user', 'subjects.category', 'subjects.classLevels', 'subjects.curricula', 'areas', 'availability'];

    /**
     * Tutors who could take this job, best first.
     *
     * @return Collection<int, array{tutor: TutorProfile, percent: int, factors: array<string, float|null>}>
     */
    public function candidates(Requirement $requirement, int $limit): Collection
    {
        $requirement->loadMissing(Requirement::RELATIONS);

        return $this->suitable($requirement)
            ->whereHas('subjects', fn (Builder $subject) => $subject->whereIn('category_id', $requirement->subjects->modelKeys()))
            ->with(self::TUTOR_RELATIONS)
            ->get()
            ->map(function (TutorProfile $tutor) use ($requirement): array {
                $factors = $this->factors($requirement, $tutor);

                return ['tutor' => $tutor, 'percent' => MatchScore::percent($factors) ?? 0, 'factors' => $factors];
            })
            ->filter(fn (array $row): bool => $row['factors']['location'] !== 0.0)
            ->sortBy([
                fn (array $a, array $b): int => $this->rank($b) <=> $this->rank($a),
                fn (array $a, array $b): int => $a['tutor']->id <=> $b['tutor']->id,
            ])
            ->take($limit)
            ->values();
    }

    /** Whether this tutor may apply at all. */
    public function allows(Requirement $requirement, TutorProfile $tutor): bool
    {
        return $this->suitable($requirement)->whereKey($tutor->id)->exists();
    }

    /** @return array<string, float|null> Each from 0 to 1. */
    public function factors(Requirement $requirement, TutorProfile $tutor): array
    {
        $wanted = $requirement->subjects->modelKeys();
        $taught = $tutor->subjects->whereIn('category_id', $wanted);
        $free = $tutor->availability->where('slot', $requirement->slot)->pluck('weekday');
        $asks = $taught->min('salary_minor');

        return [
            'subject' => $taught->sum(fn (TutorSubject $subject): float => $this->subjectFit($requirement, $subject)) / max(1, count($wanted)),
            'location' => $requirement->mode === 'online' ? null : $this->location($requirement->area, $tutor),
            'time' => $free->intersect($requirement->days)->count() / max(1, count($requirement->days)),
            // Someone who asks a quarter more than the offer gets half the points.
            'budget' => $asks === null ? null : max(0.0, min(1.0, 1 - 2 * ($asks - $requirement->salary_minor) / $requirement->salary_minor)),
            ...MatchScore::strength($tutor),
        ];
    }

    /** @param array{tutor: TutorProfile, percent: int} $row */
    private function rank(array $row): int
    {
        return $row['percent'] + ($row['tutor']->priority_until?->isFuture() ? self::PRIORITY : 0);
    }

    /** @return Builder<TutorProfile> */
    private function suitable(Requirement $requirement): Builder
    {
        return TutorSearch::visible()
            ->whereIn('teach_mode', [$requirement->mode, 'both'])
            ->when($requirement->tutor_gender, fn (Builder $query, string $gender) => $query
                ->whereHas('user', fn (Builder $user) => $user->where('gender', $gender)));
    }

    /** A tutor who left the classes or curricula empty is not marked down for it. */
    private function subjectFit(Requirement $requirement, TutorSubject $subject): float
    {
        $misses = fn (Collection $offered, ?int $wanted): bool => $wanted !== null
            && $offered->isNotEmpty() && ! $offered->contains('id', $wanted);

        return ($misses($subject->classLevels, $requirement->class_level_id) ? 0.5 : 1.0)
            * ($misses($subject->curricula, $requirement->curriculum_id) ? 0.8 : 1.0);
    }

    private function location(Area $area, TutorProfile $tutor): float
    {
        return match (true) {
            $tutor->areas->contains('id', $area->id) => 1.0,
            // Teaches in the whole area around it, or in a part of it.
            $area->kind === Area::SUB_AREA && $tutor->areas->contains('id', $area->parent_id) => 1.0,
            $tutor->areas->contains('parent_id', $area->id) => 0.9,
            $area->kind === Area::SUB_AREA && $tutor->areas->contains('parent_id', $area->parent_id) => 0.5,
            default => 0.0,
        };
    }
}
