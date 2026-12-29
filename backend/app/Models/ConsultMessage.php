<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['consult_booking_id', 'from_expert', 'body'])]
class ConsultMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_expert' => 'boolean', 'body' => 'encrypted'];
    }
}
