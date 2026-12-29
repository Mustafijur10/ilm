<?php

namespace App\Models;

use App\Domain\Safety\Enums\Outcome;
use App\Domain\Safety\Enums\ReportType;
use App\Domain\Safety\Enums\Severity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'reporter_id', 'reporter_name', 'reporter_phone', 'about_user_id', 'about_text', 'placement_id', 'type', 'severity',
    'details', 'paused_contact', 'due_at', 'resolved_at', 'resolved_by', 'outcome', 'answer',
])]
class Report extends Model
{
    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function about(): BelongsTo
    {
        return $this->belongsTo(User::class, 'about_user_id');
    }

    /** @return BelongsTo<Placement, $this> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(Placement::class);
    }

    /** @return HasMany<ReportEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ReportEvent::class)->orderBy('id');
    }

    /** @return HasMany<ReportFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ReportFile::class)->orderBy('id');
    }

    public function reference(): string
    {
        return 'RP-'.(1000 + $this->id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ReportType::class,
            'severity' => Severity::class,
            'outcome' => Outcome::class,
            'paused_contact' => 'boolean',
            'due_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
