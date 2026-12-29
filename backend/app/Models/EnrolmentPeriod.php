<?php

namespace App\Models;

use App\Domain\Classes\Enums\PeriodStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month of a class: what an order pays for. */
#[Fillable(['enrolment_id', 'fee_minor', 'teacher_percent', 'starts_on', 'ends_on', 'status'])]
class EnrolmentPeriod extends Model
{
    /** @return BelongsTo<Enrolment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(Enrolment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PeriodStatus::class, 'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d'];
    }
}
