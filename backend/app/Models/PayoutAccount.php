<?php

namespace App\Models;

use App\Domain\Payments\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Where a teacher or consultant gets paid. */
#[Fillable(['user_id', 'method', 'name', 'number', 'bank_name', 'branch', 'routing'])]
#[Hidden(['number'])]
class PayoutAccount extends Model
{
    public const array DETAILS = ['method', 'name', 'number', 'bank_name', 'branch', 'routing'];

    /** Enough to recognise the account, not enough to use it. */
    public static function mask(?string $number): ?string
    {
        return $number === null ? null : Str::mask($number, '•', 0, -3);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'number' => 'encrypted'];
    }
}
