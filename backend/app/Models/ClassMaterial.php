<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A file or a link that students can open. */
#[Fillable(['classroom_id', 'title', 'kind', 'path', 'mime', 'size', 'link'])]
class ClassMaterial extends Model
{
    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /** @return BelongsToMany<Enrolment, $this> */
    public function viewers(): BelongsToMany
    {
        return $this->belongsToMany(Enrolment::class, 'class_material_views');
    }
}
