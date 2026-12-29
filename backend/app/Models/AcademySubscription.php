<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** One student in one course: "waiting" for the first payment, "active" or "ended". */
#[Fillable(['user_id', 'academy_trial_id', 'academy_course_id', 'academy_plan_id', 'tutor_profile_id', 'student_name', 'student_age', 'country', 'timezone', 'meeting_link', 'currency', 'price_minor', 'classes', 'minutes', 'teacher_percent', 'status', 'end_reason', 'ended_at'])]
class AcademySubscription extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AcademyCourse, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(AcademyCourse::class, 'academy_course_id');
    }

    /** @return BelongsTo<AcademyPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AcademyPlan::class, 'academy_plan_id');
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return HasMany<AcademyTime, $this> */
    public function times(): HasMany
    {
        return $this->hasMany(AcademyTime::class);
    }

    /** @return HasMany<AcademyPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(AcademyPeriod::class);
    }

    /** @return HasMany<AcademySession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(AcademySession::class);
    }

    /** @return HasMany<AcademyReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(AcademyReport::class);
    }

    /** Paid classes that did not take place yet. */
    public function classesLeft(): int
    {
        return (int) $this->periods()->where('status', 'paid')->sum(DB::raw('cast(classes as signed) - used - returned'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }
}
