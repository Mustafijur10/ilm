<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'percent', 'amount_minor', 'max_uses', 'used', 'ends_at', 'is_active'])]
class Coupon extends Model
{
    public function isUsable(): bool
    {
        return $this->is_active
            && ($this->ends_at === null || $this->ends_at->isFuture())
            && ($this->max_uses === null || $this->used < $this->max_uses);
    }

    public function discountOn(int $priceMinor): int
    {
        return min($priceMinor, $this->percent === null ? $this->amount_minor : intdiv($priceMinor * $this->percent + 50, 100));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ends_at' => 'datetime'];
    }
}
