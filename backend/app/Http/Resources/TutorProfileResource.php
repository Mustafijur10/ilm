<?php

namespace App\Http\Resources;

use App\Models\Area;
use App\Models\TutorProfile;
use App\Models\TutorSubject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * For the tutor and for staff, never for the public.
 *
 * @mixin TutorProfile
 */
class TutorProfileResource extends JsonResource
{
    public const array RELATIONS = [
        'user', 'subjects.category', 'subjects.classLevels', 'subjects.curricula', 'areas', 'availability', 'references', 'verifications',
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $steps = $this->steps();

        return [
            ...$this->only([
                'slug', 'headline', 'about', 'institution', 'qualification', 'experience_years', 'teach_mode',
                'is_school_teacher', 'level',
            ]),
            'name' => $this->user->name,
            'photo_url' => $this->photo === null ? null : "/api/v1/photos/{$this->photo}",
            'declaration_signed' => $this->declaration_signed_at !== null,
            'subjects' => $this->subjects->map(fn (TutorSubject $subject): array => [
                'category_id' => $subject->category_id,
                'name' => $subject->category->name(),
                'salary_minor' => $subject->salary_minor,
                'class_levels' => $subject->classLevels->map(fn ($level): array => ['id' => $level->id, 'name' => $level->name()]),
                'curricula' => $subject->curricula->map(fn ($item): array => ['id' => $item->id, 'name' => $item->name()]),
            ]),
            'areas' => $this->areas->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name()]),
            'availability' => $this->availability->map->only(['weekday', 'slot'])->values(),
            'references' => $this->references->map(fn ($person): array => [
                ...$person->only(['id', 'name', 'phone', 'relation']),
                'called' => $person->called_at !== null,
            ]),
            'steps' => $steps,
            'completion_percent' => intdiv(100 * count(array_filter($steps)), count($steps)),
        ];
    }
}
