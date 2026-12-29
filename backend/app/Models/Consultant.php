<?php

namespace App\Models;

use App\Domain\Accounts\Enums\AccountStatus;
use Database\Factories\ConsultantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'user_id', 'slug', 'consult_category_id', 'title', 'focus', 'about', 'languages', 'modes', 'fee_minor', 'minutes', 'status', 'staff_note',
    'submitted_at', 'verified_at', 'rating', 'review_count',
])]
class Consultant extends Model
{
    /** @use HasFactory<ConsultantFactory> */
    use HasFactory;

    public const array MODES = ['video', 'voice', 'chat'];

    public const array LANGUAGES = ['bn', 'en'];

    protected $attributes = ['status' => 'draft', 'minutes' => 45, 'review_count' => 0];

    public static function for(User $user): self
    {
        return self::firstOrCreate(['user_id' => $user->id], [
            'slug' => (Str::limit(Str::slug($user->name), 80, '') ?: 'expert').'-'.Str::lower(Str::random(6)),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ConsultCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ConsultCategory::class, 'consult_category_id');
    }

    /** @return HasMany<ConsultantCredential, $this> */
    public function credentials(): HasMany
    {
        return $this->hasMany(ConsultantCredential::class);
    }

    /** @return HasMany<ConsultantTime, $this> */
    public function times(): HasMany
    {
        return $this->hasMany(ConsultantTime::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /** @return HasMany<ConsultantDayOff, $this> */
    public function daysOff(): HasMany
    {
        return $this->hasMany(ConsultantDayOff::class)->orderBy('day');
    }

    /** @return HasMany<ConsultBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(ConsultBooking::class);
    }

    /** Whom clients can find and book. @param Builder<self> $query */
    public function scopePublic(Builder $query): void
    {
        $query->where('status', 'verified')->whereHas('user', fn ($user) => $user->where('status', AccountStatus::Active))
            ->whereHas('category', fn ($category) => $category->where('is_active', true));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['languages' => 'array', 'modes' => 'array', 'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'rating' => 'float'];
    }
}
