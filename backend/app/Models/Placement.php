<?php

namespace App\Models;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Placements\Enums\EndReason;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PlacementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A tutor teaches a student: from the agreement to the last day, with its one-time fee. */
#[Fillable([
    'requirement_id', 'application_id', 'guardian_id', 'tutor_profile_id', 'status', 'salary_minor', 'starts_on', 'rate_percent',
    'agreed_fee_minor', 'rules', 'fee_minor', 'fee_status', 'first_salary_on', 'due_on', 'settled_on', 'paid_on_time', 'paused_at',
    'ended_on', 'end_reason', 'ended_by', 'replacement_requested_at',
])]
class Placement extends Model
{
    /** @use HasFactory<PlacementFactory> */
    use HasFactory;

    public const array RELATIONS = [
        'requirement.subjects', 'requirement.classLevel', 'requirement.area', 'guardian', 'tutorProfile.user', 'review', 'openReview', 'lastReview',
    ];

    /** All dates of a placement are days in Bangladesh. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Asia/Dhaka')->shiftTimezone('UTC');
    }

    /** @return BelongsTo<Requirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return HasMany<PlacementCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(PlacementCheckin::class)->latest('id');
    }

    /** @return HasMany<FeeReminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(FeeReminder::class);
    }

    /** @return HasMany<FeeReviewRequest, $this> */
    public function feeReviews(): HasMany
    {
        return $this->hasMany(FeeReviewRequest::class);
    }

    /** @return HasOne<FeeReviewRequest, $this> The tutor waits for an answer. */
    public function openReview(): HasOne
    {
        return $this->hasOne(FeeReviewRequest::class)->where('status', FeeReviewRequest::OPEN);
    }

    /** @return HasOne<FeeReviewRequest, $this> */
    public function lastReview(): HasOne
    {
        return $this->hasOne(FeeReviewRequest::class)->latestOfMany();
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function reference(): string
    {
        return 'PL-'.(1000 + $this->id);
    }

    /** Whole days since the first class. Day 0 is the first day. */
    public function age(): int
    {
        return (int) $this->starts_on->diffInDays(self::today(), false);
    }

    /** What people see: the stored status, or what the dates made of it. */
    public function feeState(): string
    {
        return match (true) {
            $this->fee_status !== FeeStatus::Due => $this->fee_status->value,
            $this->paused_at !== null => 'paused',
            $this->due_on->lt(self::today()) => 'overdue',
            default => 'due',
        };
    }

    public function canBeReplaced(): bool
    {
        return $this->replacement_requested_at === null && $this->age() <= $this->rules['replacement_days'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeManageableBy(Builder $query, User $staff): void
    {
        if (! $staff->can(Permission::ManagePlacements->value)) {
            $query->whereRaw('1 = 0');
        } elseif ($staff->role() === Role::AreaCoordinator) {
            $query->whereHas('requirement', fn (Builder $requirement) => $requirement->manageableBy($staff));
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PlacementStatus::class,
            'fee_status' => FeeStatus::class,
            'end_reason' => EndReason::class,
            'rules' => 'array',
            'starts_on' => 'immutable_date:Y-m-d',
            'first_salary_on' => 'immutable_date:Y-m-d',
            'due_on' => 'immutable_date:Y-m-d',
            'settled_on' => 'immutable_date:Y-m-d',
            'ended_on' => 'immutable_date:Y-m-d',
            'paid_on_time' => 'boolean',
            'paused_at' => 'datetime',
            'replacement_requested_at' => 'datetime',
        ];
    }
}
