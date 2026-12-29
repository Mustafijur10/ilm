<?php

namespace App\Models;

use App\Domain\Tutors\Enums\DocumentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kind', 'path', 'original_name', 'mime', 'size'])]
#[Hidden(['path'])]
class VerificationDocument extends Model
{
    /** @return BelongsTo<Verification, $this> */
    public function verification(): BelongsTo
    {
        return $this->belongsTo(Verification::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => DocumentKind::class];
    }
}
