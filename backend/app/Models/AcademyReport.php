<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the teacher writes to the family once a month. */
#[Fillable(['academy_subscription_id', 'tutor_profile_id', 'month', 'rating', 'progress', 'next_goals'])]
class AcademyReport extends Model
{
    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }
}
