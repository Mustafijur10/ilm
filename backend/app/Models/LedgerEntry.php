<?php

namespace App\Models;

use App\Domain\Payments\Account;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['account', 'user_id', 'currency', 'amount_minor'])]
class LedgerEntry extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<LedgerJournal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(LedgerJournal::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['account' => Account::class];
    }
}
