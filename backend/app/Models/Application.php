<?php

namespace App\Models;

use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\DemoStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['requirement_id', 'tutor_profile_id', 'status', 'source', 'message', 'match_percent', 'shortlisted_at'])]
class Application extends Model
{
    /** @return BelongsTo<Requirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return HasMany<DemoClass, $this> */
    public function demos(): HasMany
    {
        return $this->hasMany(DemoClass::class);
    }

    /** @return HasOne<DemoClass, $this> The one that still counts. */
    public function demo(): HasOne
    {
        return $this->hasOne(DemoClass::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->whereIn('status', [DemoStatus::Proposed, DemoStatus::Accepted]),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ApplicationStatus::class, 'shortlisted_at' => 'datetime'];
    }
}
