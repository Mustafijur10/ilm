<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Append-only. */
#[Fillable(['application_id', 'viewer_id', 'shown_user_id', 'ip'])]
class ContactReveal extends Model
{
    public const UPDATED_AT = null;
}
