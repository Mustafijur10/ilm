<?php

namespace App\Models;

use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'reference', 'user_id', 'kind', 'item_id', 'title_en', 'title_bn', 'details_en', 'details_bn', 'currency', 'price_minor',
    'discount_minor', 'credit_minor', 'total_minor', 'refunded_minor', 'coupon_id', 'status', 'paid_at', 'expires_at',
])]
class Order extends Model
{
    protected $attributes = ['discount_minor' => 0, 'credit_minor' => 0, 'refunded_minor' => 0];

    protected static function booted(): void
    {
        // The number people write on a bank transfer.
        static::created(fn (self $order) => $order->updateQuietly(['reference' => 'ILM-'.(40000 + $order->id)]));
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasOne<Payment, $this> */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function title(): string
    {
        return app()->getLocale() === 'bn' ? $this->title_bn : $this->title_en;
    }

    public function details(): ?string
    {
        return app()->getLocale() === 'bn' ? $this->details_bn : $this->details_en;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => OrderKind::class, 'status' => OrderStatus::class, 'paid_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
