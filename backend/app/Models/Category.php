<?php

namespace App\Models;

use App\Domain\Catalog\HasTranslatedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['parent_id', 'kind', 'slug', 'name_en', 'name_bn', 'credentials_en', 'credentials_bn', 'mode', 'status', 'sort'])]
class Category extends Model
{
    use HasTranslatedName;

    public const string SKILL = 'skill';

    public const array CHILD_KIND = ['' => 'category', 'category' => 'subcategory', 'subcategory' => self::SKILL];

    public const array STATUSES = ['live', 'review', 'off'];

    public const array MODES = ['home', 'online', 'both'];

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

    /**
     * Skills people can choose: switched on, inside a subcategory and category that are on too.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpenSkills(Builder $query): void
    {
        $query->where('kind', self::SKILL)->where('status', 'live')->whereHas(
            'parent',
            fn (Builder $sub) => $sub->where('status', 'live')
                ->whereHas('parent', fn (Builder $top) => $top->where('status', 'live')),
        );
    }
}
