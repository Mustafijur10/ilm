<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A number of classes a month, with a price in paisa. */
#[Fillable(['name_en', 'name_bn', 'days_per_week', 'classes', 'minutes', 'price_minor', 'features_en', 'features_bn', 'is_popular', 'sort', 'is_active'])]
class AcademyPlan extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['features_en' => 'array', 'features_bn' => 'array', 'is_popular' => 'boolean', 'is_active' => 'boolean'];
    }
}
