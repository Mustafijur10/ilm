<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['day'])]
class ConsultantDayOff extends Model
{
    public $timestamps = false;

    protected $table = 'consultant_days_off';
}
