<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who opened which private document, and when. Never changed or deleted. */
#[Fillable(['document_id', 'tutor_user_id', 'kind', 'viewer_id', 'ip'])]
class DocumentView extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
