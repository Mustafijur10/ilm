<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['up_to_minor', 'rate_percent', 'cap_minor'])]
class FeeSlab extends Model
{
    public $timestamps = false;
}
