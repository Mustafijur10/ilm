<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The video of a lesson: "running", then "ready" or "failed". */
#[Fillable(['class_session_id', 'external_id', 'status', 'path', 'seconds', 'size', 'deleted_at'])]
class Recording extends Model
{
    /** @return BelongsTo<ClassSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    /** @param Builder<self> $query */
    public function scopeWatchable(Builder $query): void
    {
        $query->where('status', 'ready')->whereNull('deleted_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }
}
