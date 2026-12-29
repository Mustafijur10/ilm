<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The file lies on the private disk. */
#[Fillable(['kind', 'title', 'number', 'path', 'mime', 'size'])]
#[Hidden(['path'])]
class ConsultantCredential extends Model
{
    public const array KINDS = ['licence', 'degree', 'reference', 'cv'];

    /** @return BelongsTo<Consultant, $this> */
    public function consultant(): BelongsTo
    {
        return $this->belongsTo(Consultant::class);
    }
}
