<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Only guardians with a real placement can write one, once. */
#[Fillable(['placement_id', 'tutor_profile_id', 'guardian_id', 'rating', 'comment', 'hidden_at'])]
class Review extends Model
{
    /** @return BelongsTo<Placement, $this> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return BelongsTo<User, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    public function scopeShown(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /** "Farhana A.": enough to be believable, not enough to be found. */
    public function author(): string
    {
        $words = preg_split('/\s+/u', trim($this->guardian->name));

        return $words[0].(count($words) > 1 ? ' '.mb_substr(end($words), 0, 1).'.' : '');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }
}
