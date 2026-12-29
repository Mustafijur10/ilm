<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A weekly time, on the clock of the family. */
#[Fillable(['weekday', 'starts_at'])]
class AcademyTime extends Model
{
    public $timestamps = false;
}
