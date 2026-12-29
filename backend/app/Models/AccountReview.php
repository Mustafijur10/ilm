<?php

namespace App\Models;

use App\Domain\Accounts\Enums\ReviewDecision;
use App\Domain\Accounts\Enums\ReviewReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['reviewer_id', 'decision', 'reason', 'note'])]
class AccountReview extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decision' => ReviewDecision::class,
            'reason' => ReviewReason::class,
        ];
    }
}
