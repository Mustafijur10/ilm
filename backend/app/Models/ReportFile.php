<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['report_id', 'path'])]
class ReportFile extends Model
{
    public const UPDATED_AT = null;
}
