<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Hours of a weekday, on the clock of Bangladesh. */
#[Fillable(['weekday', 'starts_at', 'ends_at'])]
class ConsultantTime extends Model
{
    public $timestamps = false;
}
