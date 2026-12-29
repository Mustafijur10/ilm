<?php

namespace App\Http\Resources;

use App\Models\Area;
use App\Models\ClassLevel;
use App\Models\Curriculum;
use App\Models\Review;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What every visitor may see of a tutor. Add nothing here that identifies the
 * person further: phone, email, references and documents stay private.
 *
 * @mixin TutorProfile
 */
class PublicTutorResource extends JsonResource
{
    private ?int $match = null;

    /** @var list<int> Subjects that fit the search, shown first. */
    private array $subjectIds = [];

    /** @var list<int> */
    private array $areaIds = [];

    /**
     * @param  list<int>  $subjectIds
     * @param  list<int>  $areaIds
     */
    public function found(?int $match, array $subjectIds, array $areaIds): self
    {
        [$this->match, $this->subjectIds, $this->areaIds] = [$match, $subjectIds, $areaIds];

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $first = fn (array $ids) => fn (Area|TutorSubject $item): int => in_array($item->id, $ids, true) ? 0 : 1;
        $subjects = $this->subjects->sortBy($first($this->subjectIds))->values();
        $priced = $this->subjectIds === [] ? $subjects : $subjects->whereIn('id', $this->subjectIds);

        return [
            ...$this->only(['slug', 'headline', 'institution', 'experience_years', 'teach_mode', 'level', 'rating', 'review_count']),
            'name' => $this->user->name,
            'female' => $this->user->gender === 'female',
            'photo_url' => $this->photo === null ? null : "/api/v1/photos/{$this->photo}",
            'subjects' => $subjects->map(fn (TutorSubject $subject): string => $subject->category->name()),
            'classes' => $subjects->flatMap->classLevels->unique('id')->sortBy('sort')->values()
                ->map(fn (ClassLevel $class): string => $class->name()),
            'areas' => $this->teachesInHomes()
                ? $this->areas->sortBy($first($this->areaIds))->values()->map(fn (Area $area): string => $area->name())
                : [],
            // The lowest price of the subjects that were searched for.
            'salary_minor' => $priced->min('salary_minor'),
            'match' => $this->match,
        ];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return [
            ...$this->resolve(),
            'about' => $this->about,
            'qualification' => $this->qualification,
            'city' => $this->areas->first()?->parent === null ? null : $this->cityOf($this->areas->first())->name(),
            'subject_rows' => $this->subjects->map(fn (TutorSubject $subject): array => [
                'name' => $subject->category->name(),
                'salary_minor' => $subject->salary_minor,
                'classes' => $subject->classLevels->map(fn (ClassLevel $class): string => $class->name()),
                'curricula' => $subject->curricula->map(fn (Curriculum $item): string => $item->name()),
            ]),
            'reviews' => $this->reviews()->shown()->with('guardian:id,name')->latest('id')->limit(10)->get()
                ->map(fn (Review $review): array => [...$review->only(['rating', 'comment', 'created_at']), 'author' => $review->author()]),
            'availability' => $this->availability->map->only(['weekday', 'slot'])->values(),
        ];
    }

    private function cityOf(Area $area): Area
    {
        while ($area->parent !== null) {
            $area = $area->parent;
        }

        return $area;
    }
}
