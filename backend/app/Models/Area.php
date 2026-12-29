<?php

namespace App\Models;

use App\Domain\Catalog\HasTranslatedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['parent_id', 'kind', 'slug', 'name_en', 'name_bn', 'is_live', 'coordinator_id', 'sort'])]
class Area extends Model
{
    use HasTranslatedName;

    public const string CITY = 'city';

    public const string AREA = 'area';

    public const string SUB_AREA = 'sub_area';

    /** What may be created inside each kind; null is the top level. */
    public const array CHILD_KIND = ['' => self::CITY, self::CITY => self::AREA, self::AREA => self::SUB_AREA];

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('id');
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Open for guardians, by itself or as part of an open area. */
    public function isOpen(): bool
    {
        return $this->is_live || ($this->parent?->isOpen() ?? false);
    }

    /**
     * These areas and everything inside them.
     *
     * @param  iterable<int>  $ids
     * @return list<int>
     */
    public static function withInside(iterable $ids): array
    {
        $found = $level = collect($ids);

        while ($level->isNotEmpty()) {
            $level = self::whereIn('parent_id', $level)->pluck('id');
            $found = $found->merge($level);
        }

        return $found->unique()->values()->all();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_live' => 'boolean'];
    }
}
