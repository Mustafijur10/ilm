<?php

namespace App\Models;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\Enums\Audience;
use App\Domain\Classes\Enums\ClassroomStatus;
use Database\Factories\ClassroomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A teacher's online class: one group of students with its own seats and weekly times. */
#[Fillable(['slug', 'tutor_profile_id', 'category_id', 'class_level_id', 'copied_from_id', 'title', 'about', 'audience', 'is_recorded', 'seats', 'fee_minor', 'teacher_percent', 'starts_on', 'chapters', 'chapters_done', 'status', 'answer', 'listing_paid_at', 'submitted_at', 'approved_at', 'paused_on'])]
class Classroom extends Model
{
    /** @return BelongsTo<TutorProfile, $this> */
    public function tutorProfile(): BelongsTo
    {
        return $this->belongsTo(TutorProfile::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<ClassLevel, $this> */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    /** @return HasMany<ClassroomTime, $this> */
    public function times(): HasMany
    {
        return $this->hasMany(ClassroomTime::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /** @return HasMany<ClassroomWaitlist, $this> */
    public function waitlist(): HasMany
    {
        return $this->hasMany(ClassroomWaitlist::class);
    }

    /** @return HasMany<Enrolment, $this> */
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    /** @return HasMany<ClassSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** @return HasMany<ClassMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(ClassMaterial::class);
    }

    /** @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /** @return HasMany<ClassTest, $this> */
    public function tests(): HasMany
    {
        return $this->hasMany(ClassTest::class);
    }

    /** @return HasMany<ClassPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(ClassPost::class);
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @use HasFactory<ClassroomFactory> */
    use HasFactory;

    protected $attributes = ['is_recorded' => false, 'chapters_done' => 0];

    /**
     * Classrooms everyone may see and join.
     *
     * @param  Builder<self>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('classrooms.status', ClassroomStatus::Live)
            ->whereHas('tutorProfile.user', fn (Builder $user) => $user->where('status', AccountStatus::Active)->whereNull('contact_paused_at'));
    }

    /**
     * Counts the seats that are gone: active students, and payments under way.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithTaken(Builder $query): void
    {
        $query->withCount(['enrolments as taken' => fn (Builder $enrolment) => Enrolments::holdingSeat($enrolment)]);
    }

    public function reference(): string
    {
        return 'CL-'.(1000 + $this->id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['audience' => Audience::class, 'status' => ClassroomStatus::class, 'is_recorded' => 'boolean', 'starts_on' => 'immutable_date:Y-m-d', 'paused_on' => 'immutable_date:Y-m-d', 'listing_paid_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime'];
    }
}
