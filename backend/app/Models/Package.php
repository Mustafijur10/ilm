<?php

namespace App\Models;

use App\Domain\Catalog\HasTranslatedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'group', 'name_en', 'name_bn', 'price_minor', 'currency', 'classes_per_month', 'is_active', 'sort'])]
class Package extends Model
{
    use HasTranslatedName;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
