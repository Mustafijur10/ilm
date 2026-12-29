<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One class: "planned", then "done", "missed" by the student, "teacher_missed" or "cancelled". */
#[Fillable(['academy_subscription_id', 'tutor_profile_id', 'academy_period_id', 'starts_at', 'minutes', 'status', 'note', 'marked_at'])]
class AcademySession extends Model
{
    /** @return BelongsTo<AcademySubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(AcademySubscription::class, 'academy_subscription_id');
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'marked_at' => 'datetime'];
    }
}
