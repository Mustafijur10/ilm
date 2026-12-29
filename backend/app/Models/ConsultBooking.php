<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What people write here is hidden by default, so no list can show it by accident. */
#[Fillable([
    'consultant_id', 'user_id', 'consult_category_id', 'kind', 'mode', 'starts_at', 'minutes', 'price_minor', 'commission_percent', 'status',
    'held_until', 'topic', 'plan', 'note', 'moved_from', 'moves', 'cancelled_by', 'client_joined_at', 'client_seen_at', 'expert_joined_at',
    'expert_seen_at', 'reminded_at', 'finished_at', 'released_at', 'rating', 'comment',
])]
#[Hidden(['topic', 'plan', 'note', 'comment'])]
class ConsultBooking extends Model
{
    public const array KINDS = ['full', 'short', 'follow_up'];

    protected $attributes = ['moves' => 0];

    /** @return BelongsTo<Consultant, $this> */
    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class);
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

    /** @return HasMany<ConsultMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ConsultMessage::class);
    }

    /** @return HasMany<ConsultDispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(ConsultDispute::class);
    }

    /** Bookings that keep a time busy. @param Builder<self> $query */
    public function scopeBusy(Builder $query): void
    {
        $query->where(fn ($either) => $either->where('status', 'confirmed')
            ->orWhere(fn ($held) => $held->where('status', 'held')->where('held_until', '>', now())));
    }

    public function reference(): string
    {
        return 'CS-'.(1000 + $this->id);
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->minutes);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...array_fill_keys(['topic', 'plan', 'note'], 'encrypted'),
            ...array_fill_keys(['starts_at', 'held_until', 'moved_from', 'client_joined_at', 'client_seen_at', 'expert_joined_at', 'expert_seen_at', 'reminded_at', 'finished_at', 'released_at'], 'immutable_datetime'),
        ];
    }
}
