<?php

namespace App\Models;

use App\Domain\Growth\Channel;
use App\Domain\Payments\Enums\ExpenseCategory;
use App\Domain\Payments\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Money ILM spent itself. A mistake is voided, never changed. */
#[Fillable(['day', 'category', 'channel', 'note', 'amount_minor', 'method', 'created_by', 'voided_at'])]
class Expense extends Model
{
    public function reference(): string
    {
        return 'EX-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'day' => 'immutable_date', 'category' => ExpenseCategory::class, 'channel' => Channel::class,
            'method' => PaymentMethod::class, 'voided_at' => 'datetime',
        ];
    }
}
