<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\Requirement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What tutors may see too. The guardian's name, number and address stay out.
 *
 * @mixin Requirement
 */
class RequirementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only([
                'id', 'status', 'student_gender', 'mode', 'landmark', 'days', 'slot', 'tutor_gender', 'salary_minor',
                'note', 'published_at', 'created_at',
            ]),
            'start_date' => $this->start_date?->format('Y-m-d'),
            'reference' => $this->reference(),
            'title' => $this->title(),
            'subjects' => $this->subjects->map(fn (Category $subject): string => $subject->name()),
            'class' => $this->classLevel?->name(),
            'curriculum' => $this->curriculum?->name(),
            'area' => $this->area?->name(),
        ];
    }
}
