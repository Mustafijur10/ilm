<?php

namespace App\Models;

use App\Domain\Placements\Enums\ReviewReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tutor asks to lower or drop a fee. While it is open, no reminder and no pause. */
#[Fillable(['placement_id', 'reason', 'note', 'status', 'new_fee_minor', 'answer', 'decided_by', 'decided_at'])]
class FeeReviewRequest extends Model
{
    public const string OPEN = 'open';

    public const string ACCEPTED = 'accepted';

    public const string DECLINED = 'declined';

    /** @return BelongsTo<Placement, $this> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reason' => ReviewReason::class, 'decided_at' => 'datetime'];
    }
}
