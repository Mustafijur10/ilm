<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One lesson. */
#[Fillable(['classroom_id', 'starts_at', 'minutes', 'topic', 'is_planned', 'started_at', 'ended_at', 'cancelled_at'])]
class ClassSession extends Model
{
    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return HasMany<ClassAttendance, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    /** @return HasMany<Recording, $this> */
    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->minutes);
    }

    public function state(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->ended_at !== null || $this->endsAt()->isPast() => 'done',
            $this->started_at !== null => 'live',
            default => 'planned',
        };
    }

    /**
     * Lessons that took place.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDone(Builder $query): void
    {
        $query->whereNull('cancelled_at')->where(fn (Builder $either) => $either
            ->whereNotNull('ended_at')
            ->orWhereRaw('date_add(starts_at, interval minutes minute) < ?', [now()]));
    }

    /** @param Builder<self> $query */
    public function scopeAhead(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereNull('ended_at')
            ->whereRaw('date_add(starts_at, interval minutes minute) >= ?', [now()])->orderBy('starts_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'is_planned' => 'boolean', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
