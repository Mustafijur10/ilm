<?php

namespace App\Http\Resources;

use App\Models\AcademySubscription;
use App\Models\AcademyTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AcademySubscription */
class AcademySubscriptionResource extends JsonResource
{
    public const array RELATIONS = ['course', 'plan', 'tutorProfile.user', 'user', 'times'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            ...$this->only(['id', 'student_name', 'student_age', 'country', 'timezone', 'meeting_link', 'currency', 'price_minor', 'classes', 'minutes', 'status', 'end_reason', 'academy_course_id']),
            'course' => $this->course->getAttribute("title_{$locale}"),
            'plan' => $this->plan->getAttribute("name_{$locale}"),
            'teacher' => ['id' => $this->tutor_profile_id, 'name' => $this->tutorProfile->user->name],
            'family' => $this->user->name,
            'left' => $this->classesLeft(),
            'times' => $this->times->map(fn (AcademyTime $time): array => ['weekday' => $time->weekday, 'starts_at' => substr($time->starts_at, 0, 5)]),
        ];
    }
}
