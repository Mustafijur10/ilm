<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A number of classes a month, with a price in each currency. */
#[Fillable(['name_en', 'name_bn', 'days_per_week', 'classes', 'minutes', 'prices', 'features_en', 'features_bn', 'is_popular', 'sort', 'is_active'])]
class AcademyPlan extends Model
{
    public const array CURRENCIES = ['USD', 'GBP', 'AED'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['prices' => 'array', 'features_en' => 'array', 'features_bn' => 'array', 'is_popular' => 'boolean', 'is_active' => 'boolean'];
    }
}
