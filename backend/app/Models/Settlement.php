<?php

namespace App\Models;

use App\Domain\Payments\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One day of one gateway, compared with our own books. */
#[Fillable(['method', 'day', 'payments', 'amount_minor', 'mismatches', 'to_check'])]
class Settlement extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'day' => 'date:Y-m-d', 'to_check' => 'array'];
    }
}
