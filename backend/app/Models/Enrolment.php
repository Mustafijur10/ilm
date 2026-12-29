<?php

namespace App\Models;

use App\Domain\Classes\Enums\EnrolmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student in a classroom. The account may be the student's own or a guardian's. */
#[Fillable(['classroom_id', 'user_id', 'student_name', 'class_level_id', 'status', 'trial_ends_at', 'joined_at', 'paid_until', 'ended_at', 'end_reason'])]
class Enrolment extends Model
{
    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ClassLevel, $this> */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    /** @return HasMany<EnrolmentPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(EnrolmentPeriod::class);
    }

    /** @return HasMany<ClassAttendance, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    /** @return HasMany<TestAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    /** All dates of an enrolment are days in Bangladesh. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Asia/Dhaka')->shiftTimezone('UTC');
    }

    /** What people see: the stored status, or what the dates made of it. */
    public function state(): string
    {
        return $this->status === EnrolmentStatus::Active && $this->paid_until->lt(self::today()) ? 'due' : $this->status->value;
    }

    /** Can open the classroom: paid, in the days of grace, or trying it. */
    public function isInside(): bool
    {
        return $this->status === EnrolmentStatus::Active
            || ($this->status === EnrolmentStatus::Trial && $this->trial_ends_at->isFuture());
    }

    /** @param Builder<self> $query */
    public function scopeInside(Builder $query): void
    {
        $query->where(fn (Builder $either) => $either->where('enrolments.status', EnrolmentStatus::Active)
            ->orWhere(fn (Builder $trial) => $trial->where('enrolments.status', EnrolmentStatus::Trial)->where('trial_ends_at', '>', now())));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => EnrolmentStatus::class, 'trial_ends_at' => 'immutable_datetime', 'joined_at' => 'datetime', 'ended_at' => 'datetime', 'paid_until' => 'immutable_date:Y-m-d'];
    }
}
