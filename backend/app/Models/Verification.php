<?php

namespace App\Models;

use App\Domain\Tutors\Enums\VerificationLevel;
use App\Domain\Tutors\Enums\VerificationReason;
use App\Domain\Tutors\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['level', 'status', 'submitted_at', 'reviewer_id', 'reviewed_at', 'reason', 'note', 'checks'])]
class Verification extends Model
{
    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return HasMany<VerificationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class)->orderBy('id');
    }

    public function step(): VerificationLevel
    {
        return VerificationLevel::from($this->level);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'status' => VerificationStatus::class,
            'reason' => VerificationReason::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'checks' => 'array',
        ];
    }
}
