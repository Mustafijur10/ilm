<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Money a person can spend on ILM services. Spending adds a negative row. */
#[Fillable(['user_id', 'amount_minor', 'reason', 'order_id'])]
class Credit extends Model
{
    public static function balanceOf(User $user): int
    {
        return (int) self::where('user_id', $user->id)->sum('amount_minor');
    }
}
