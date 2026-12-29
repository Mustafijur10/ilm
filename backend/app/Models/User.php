<?php

namespace App\Models;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Growth\Channel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'phone', 'phone_verified_at', 'email', 'password', 'status', 'approved_at', 'gender',
    'area_id', 'locale', 'must_change_password', 'temporary_password_expires_at', 'password_set_at',
    'terms_accepted_at', 'registration_ip', 'contact_paused_at',
    'channel', 'campaign_id', 'offers_by_sms',
])]
#[Hidden(['password', 'first_password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles;

    protected string $guard_name = 'web';

    /** Finds an account by mobile number or email, as typed on the login page. */
    public static function findByLogin(string $login): ?self
    {
        $phone = PhoneNumber::normalize($login);

        return $phone !== null
            ? self::firstWhere('phone', $phone)
            : self::firstWhere('email', Str::lower(trim($login)));
    }

    /** Every account has exactly one role. */
    public function role(): ?Role
    {
        $name = $this->roles->first()?->name;

        return $name === null ? null : Role::from($name);
    }

    public function isStaff(): bool
    {
        return in_array($this->role(), Role::STAFF, true);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return HasMany<Area, $this> Areas this coordinator looks after. */
    public function coordinatedAreas(): HasMany
    {
        return $this->hasMany(Area::class, 'coordinator_id');
    }

    /** @return HasOne<TutorProfile, $this> */
    public function tutorProfile(): HasOne
    {
        return $this->hasOne(TutorProfile::class);
    }

    /** @return HasOne<StudentProfile, $this> */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /** @return HasMany<Enrolment, $this> */
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    /** @return HasMany<UserNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    /** @return HasMany<AccountReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(AccountReview::class);
    }

    /**
     * People this staff member may review. Coordinators see only their own area.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReviewableBy(Builder $query, self $staff): void
    {
        $query->role(array_column(Role::SELF_REGISTER, 'value'))->whereNot('status', AccountStatus::Closed);

        if (! $staff->can(Permission::ApproveUsers->value)) {
            $query->whereRaw('1 = 0');
        } elseif ($staff->role() === Role::AreaCoordinator) {
            $query->whereIn('area_id', Area::withInside($staff->coordinatedAreas()->pluck('id')));
        }
    }

    /**
     * Tutors whose documents this staff member may check. Coordinators see
     * those who live or teach in their own areas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVerifiableBy(Builder $query, self $staff): void
    {
        $query->role(Role::Tutor->value)->whereNot('status', AccountStatus::Closed);

        if (! $staff->can(Permission::VerifyTutors->value)) {
            $query->whereRaw('1 = 0');
        } elseif ($staff->role() === Role::AreaCoordinator) {
            $areas = Area::withInside($staff->coordinatedAreas()->pluck('id'));
            $query->where(fn (Builder $either) => $either
                ->whereIn('area_id', $areas)
                ->orWhereHas('tutorProfile.areas', fn (Builder $area) => $area->whereIn('areas.id', $areas)));
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'first_password' => 'encrypted',
            'password_set_at' => 'datetime',
            'login_sent_at' => 'datetime',
            'status' => AccountStatus::class,
            'approved_at' => 'datetime',
            'must_change_password' => 'boolean',
            'temporary_password_expires_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'contact_paused_at' => 'datetime',
            'channel' => Channel::class,
            'offers_by_sms' => 'boolean',
        ];
    }
}
