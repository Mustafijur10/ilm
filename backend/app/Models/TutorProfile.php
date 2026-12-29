<?php

namespace App\Models;

use App\Domain\Tutors\Enums\VerificationStatus;
use Database\Factories\TutorProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'user_id', 'slug', 'photo', 'headline', 'about', 'institution', 'qualification', 'experience_years',
    'teach_mode', 'is_school_teacher', 'declaration_signed_at', 'level', 'fees_paused_at', 'priority_until', 'rating', 'review_count',
])]
class TutorProfile extends Model
{
    /** @use HasFactory<TutorProfileFactory> */
    use HasFactory;

    public const array SLOTS = ['morning', 'afternoon', 'evening'];

    /** The highest level, for tutors who pay on time and are rated well. */
    public const int TRUSTED = 5;

    protected $attributes = ['level' => 1, 'is_school_teacher' => false, 'review_count' => 0];

    public static function for(User $user): self
    {
        return self::firstOrCreate(['user_id' => $user->id], [
            // The random part keeps addresses unique and hard to guess in order.
            'slug' => (Str::limit(Str::slug($user->name), 80, '') ?: 'tutor').'-'.Str::lower(Str::random(6)),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TutorSubject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(TutorSubject::class)->orderBy('id');
    }

    /** @return BelongsToMany<Area, $this> */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class)->orderBy('areas.sort');
    }

    /** @return HasMany<TutorAvailability, $this> */
    public function availability(): HasMany
    {
        return $this->hasMany(TutorAvailability::class);
    }

    /** @return HasMany<TutorReference, $this> */
    public function references(): HasMany
    {
        return $this->hasMany(TutorReference::class)->orderBy('id');
    }

    /** @return HasMany<Verification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class)->orderBy('level');
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function teachesInHomes(): bool
    {
        return in_array($this->teach_mode, ['home', 'both'], true);
    }

    /** @return array<string, bool> The steps shown on the profile page. */
    public function steps(): array
    {
        $sent = fn (int $level): bool => $this->verifications
            ->where('level', $level)
            ->whereIn('status', [VerificationStatus::Submitted, VerificationStatus::Approved])
            ->isNotEmpty();

        return [
            'basic' => $this->photo !== null && $this->about !== null && $this->teach_mode !== null,
            'subjects' => $this->subjects->isNotEmpty(),
            'schedule' => $this->availability->isNotEmpty() && ($this->areas->isNotEmpty() || $this->teach_mode === 'online'),
            'identity' => $sent(2),
            'education' => $sent(3),
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_school_teacher' => 'boolean',
            'declaration_signed_at' => 'datetime',
            'fees_paused_at' => 'datetime',
            'priority_until' => 'datetime',
            'rating' => 'float',
        ];
    }
}
