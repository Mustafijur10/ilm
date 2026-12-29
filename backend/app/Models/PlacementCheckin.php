<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A call by our team: how the first week went, or about a late fee. */
#[Fillable(['placement_id', 'kind', 'outcome', 'note', 'staff_id'])]
class PlacementCheckin extends Model
{
    public const string WEEK_ONE = 'week_one';

    public const string FEE_CALL = 'fee_call';
}
