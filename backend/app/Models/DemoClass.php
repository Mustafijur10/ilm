<?php

namespace App\Models;

use App\Domain\Matching\Enums\DemoStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['starts_at', 'status', 'proposed_by'])]
class DemoClass extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'status' => DemoStatus::class];
    }
}
