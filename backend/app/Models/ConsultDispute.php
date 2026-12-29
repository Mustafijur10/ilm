<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['consult_booking_id', 'from_expert', 'reason', 'detail', 'status', 'warned', 'answer', 'decided_by', 'decided_at'])]
class ConsultDispute extends Model
{
    public const array REASONS = ['expert_missed', 'expert_late', 'client_missed', 'technical', 'not_professional', 'other'];

    /** @return BelongsTo<ConsultBooking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(ConsultBooking::class, 'consult_booking_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_expert' => 'boolean', 'warned' => 'boolean', 'decided_at' => 'datetime'];
    }
}
