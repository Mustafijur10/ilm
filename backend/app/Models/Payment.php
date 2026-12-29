<?php

namespace App\Models;

use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'key', 'order_id', 'method', 'amount_minor', 'fee_minor', 'currency', 'status', 'gateway_session', 'gateway_transaction',
    'failure', 'bank_reference', 'slip_path', 'slip_mime', 'confirmed_by', 'paid_at',
])]
class Payment extends Model
{
    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<PaymentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    /** @param array<string, mixed> $data Never full card numbers, PINs or keys. */
    public function log(string $kind, array $data = []): void
    {
        $this->events()->create(['kind' => $kind, 'data' => $data ?: null]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'status' => PaymentStatus::class, 'paid_at' => 'datetime'];
    }
}
