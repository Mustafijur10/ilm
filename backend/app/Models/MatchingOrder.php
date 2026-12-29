<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guardian paid for tutors picked by hand. */
#[Fillable(['requirement_id', 'package_id', 'status', 'due_at', 'delivered_at'])]
class MatchingOrder extends Model
{
    public const string UNPAID = 'unpaid';

    public const string WORKING = 'working';

    public const string DELIVERED = 'delivered';

    public const string CANCELLED = 'cancelled';

    /** @return BelongsTo<Requirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'delivered_at' => 'datetime'];
    }
}
