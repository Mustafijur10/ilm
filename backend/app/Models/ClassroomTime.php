<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A weekly lesson. The weekday (0 is Sunday) and the time are those of Bangladesh. */
#[Fillable(['weekday', 'starts_at', 'minutes'])]
class ClassroomTime extends Model
{
    public $timestamps = false;
}
