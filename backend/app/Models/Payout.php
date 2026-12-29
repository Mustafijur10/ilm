<?php

namespace App\Models;

use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The money of one person in a batch. */
#[Fillable(['payout_batch_id', 'user_id', 'amount_minor', 'status', 'hold_reason', 'method', 'name', 'number', 'bank_name', 'branch', 'routing', 'sent_at'])]
#[Hidden(['number'])]
class Payout extends Model
{
    /** @return BelongsTo<PayoutBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PayoutBatch::class, 'payout_batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): string
    {
        return "PO-{$this->id}";
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PayoutStatus::class, 'method' => PaymentMethod::class, 'number' => 'encrypted', 'sent_at' => 'datetime'];
    }
}
