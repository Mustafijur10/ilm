<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Something families abroad can learn: "quran", "language" or "school". */
#[Fillable(['slug', 'topic', 'title_en', 'title_bn', 'body_en', 'body_bn', 'ages_en', 'ages_bn', 'sort', 'is_active'])]
class AcademyCourse extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
