<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Only ever read, inserted and deleted as a whole week. */
#[Fillable(['weekday', 'slot'])]
class TutorAvailability extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'tutor_availability';

    protected $primaryKey = null;
}
