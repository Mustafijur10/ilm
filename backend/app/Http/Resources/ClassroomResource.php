<?php

namespace App\Http\Resources;

use App\Domain\Content\SafeImage;
use App\Models\Classroom;
use App\Models\ClassroomTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What everybody may see.
 *
 * @mixin Classroom
 */
class ClassroomResource extends JsonResource
{
    public const array RELATIONS = ['tutorProfile.user', 'subject.parent.parent', 'classLevel', 'times'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $tutor = $this->tutorProfile;

        return [
            ...$this->only(['id', 'slug', 'title', 'about', 'audience', 'is_recorded', 'seats', 'fee_minor', 'starts_on', 'status', 'chapters', 'chapters_done']),
            'taken' => $this->whenHas('taken'),
            'subject' => $this->subject->name(),
            'category' => $this->subject->parent->parent->only(['slug']) + ['name' => $this->subject->parent->parent->name()],
            'class_level' => $this->classLevel?->name(),
            'times' => $this->times->map(fn (ClassroomTime $time): array => [
                'weekday' => $time->weekday, 'starts_at' => substr($time->starts_at, 0, 5), 'minutes' => $time->minutes,
            ]),
            'teacher' => [
                'name' => $tutor->user->name,
                'slug' => $tutor->slug,
                'photo_url' => SafeImage::url($tutor->photo),
                'institution' => $tutor->institution,
                'level' => $tutor->level,
                'rating' => $tutor->rating,
                'review_count' => $tutor->review_count,
                'gender' => $tutor->user->gender,
            ],
        ];
    }
}
