<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['class_session_id', 'enrolment_id', 'is_present', 'seconds', 'joined_at', 'last_seen_at', 'hand_raised_at'])]
class ClassAttendance extends Model
{
    /** @return BelongsTo<ClassSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    protected $table = 'class_attendance';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_present' => 'boolean', 'joined_at' => 'datetime', 'last_seen_at' => 'datetime', 'hand_raised_at' => 'datetime'];
    }
}
