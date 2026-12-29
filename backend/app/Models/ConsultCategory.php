<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'name_en', 'name_bn', 'body_en', 'body_bn', 'proof', 'commission_percent', 'is_private', 'is_featured', 'is_active', 'sort'])]
class ConsultCategory extends Model
{
    public const array PROOFS = ['none', 'licence', 'degree', 'reference'];

    /** @return HasMany<Consultant, $this> */
    public function consultants(): HasMany
    {
        return $this->hasMany(Consultant::class);
    }

    public function name(): string
    {
        return $this->getAttribute('name_'.app()->getLocale());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_private' => 'boolean', 'is_featured' => 'boolean', 'is_active' => 'boolean'];
    }
}
