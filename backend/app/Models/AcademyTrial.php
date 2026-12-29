<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A free first class: "new", "scheduled", "done", "missed", "enrolled" or "closed". */
#[Fillable(['user_id', 'academy_course_id', 'tutor_profile_id', 'name', 'phone', 'email', 'locale', 'country', 'timezone', 'student_age', 'teacher_gender', 'message', 'status', 'starts_at', 'minutes', 'meeting_link', 'staff_note'])]
class AcademyTrial extends Model
{
    /** @return BelongsTo<AcademyCourse, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(AcademyCourse::class, 'academy_course_id');
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime'];
    }
}
