<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** People to tell when an area opens. */
#[Fillable(['area_id', 'phone', 'locale', 'notified_at'])]
class AreaWaitlist extends Model
{
    protected $table = 'area_waitlist';

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }
}
