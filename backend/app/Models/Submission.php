<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['assignment_id', 'enrolment_id', 'text', 'path', 'mime', 'submitted_at', 'mark', 'feedback', 'checked_at'])]
class Submission extends Model
{
    /** @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'checked_at' => 'datetime'];
    }
}
