<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One paid month: "unpaid", "paid" or "refunded". */
#[Fillable(['academy_subscription_id', 'classes', 'used', 'returned', 'price_minor', 'currency', 'teacher_percent', 'rate', 'status', 'starts_on', 'ends_on'])]
class AcademyPeriod extends Model
{
    protected $attributes = ['used' => 0, 'returned' => 0];

    /** @return BelongsTo<AcademySubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(AcademySubscription::class, 'academy_subscription_id');
    }

    /** What the first classes of this month are worth. The last one gets the rest of a division. */
    public function worth(int $classes): int
    {
        return intdiv($this->price_minor * $classes, $this->classes);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d'];
    }
}
