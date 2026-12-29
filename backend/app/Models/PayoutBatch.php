<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Everybody who is paid on one day. */
#[Fillable(['day', 'approved_by', 'approved_at'])]
class PayoutBatch extends Model
{
    /** @return HasMany<Payout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['day' => 'immutable_date:Y-m-d', 'approved_at' => 'datetime'];
    }
}
