<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** People to tell when a new batch opens. */
#[Fillable(['classroom_id', 'phone', 'locale', 'notified_at'])]
class ClassroomWaitlist extends Model
{
    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    protected $table = 'classroom_waitlist';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }
}
