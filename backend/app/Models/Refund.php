<?php

namespace App\Models;

use App\Domain\Payments\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id', 'payment_id', 'amount_minor', 'reason', 'note', 'answer', 'status', 'requested_by', 'decided_by', 'decided_at',
    'gateway_reference', 'sent_at',
])]
class Refund extends Model
{
    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function reference(): string
    {
        return 'RF-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => RefundStatus::class, 'decided_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
