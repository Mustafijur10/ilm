<?php

namespace App\Models;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\Enums\RequirementStatus;
use Database\Factories\RequirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'guardian_id', 'status', 'class_level_id', 'curriculum_id', 'student_gender', 'mode', 'area_id', 'landmark', 'days',
    'slot', 'tutor_gender', 'salary_minor', 'start_date', 'relation', 'note', 'source', 'published_at', 'close_reason', 'closed_at',
    'replacement_due_at',
])]
class Requirement extends Model
{
    /** @use HasFactory<RequirementFactory> */
    use HasFactory;

    /** What a tutor's job card and the guardian's page both show. */
    public const array RELATIONS = ['subjects', 'classLevel', 'curriculum', 'area.parent'];

    /** @return BelongsTo<User, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Category, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'requirement_subjects')->orderBy('categories.sort');
    }

    /** @return BelongsTo<ClassLevel, $this> */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    /** @return BelongsTo<Curriculum, $this> */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasOne<MatchingOrder, $this> The paid matching service. */
    public function assisted(): HasOne
    {
        return $this->hasOne(MatchingOrder::class)->whereIn('status', [MatchingOrder::WORKING, MatchingOrder::DELIVERED]);
    }

    /** The number people use on the phone. */
    public function reference(): string
    {
        return 'REQ-'.(1000 + $this->id);
    }

    public function title(?string $locale = null): string
    {
        $name = fn (Category|ClassLevel $item): string => ($locale ?? app()->getLocale()) === 'bn' ? $item->name_bn : $item->name_en;

        return implode(' · ', array_filter([
            $this->subjects->map($name)->implode(', '),
            $this->classLevel === null ? null : $name($this->classLevel),
        ]));
    }

    /**
     * Jobs that tutors may see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpenForTutors(Builder $query): void
    {
        $query->whereNotNull('published_at')->whereIn('status', RequirementStatus::accepting());
    }

    /**
     * Requirements this staff member may work on. Coordinators see only their own areas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeManageableBy(Builder $query, User $staff): void
    {
        if (! $staff->can(Permission::ManagePlacements->value)) {
            $query->whereRaw('1 = 0');
        } elseif ($staff->role() === Role::AreaCoordinator) {
            $query->whereIn('area_id', Area::withInside($staff->coordinatedAreas()->pluck('id')));
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => RequirementStatus::class,
            'days' => 'array',
            'start_date' => 'date:Y-m-d',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'replacement_due_at' => 'datetime',
        ];
    }
}
