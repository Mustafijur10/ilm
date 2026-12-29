<?php

namespace App\Models;

use App\Domain\Growth\Channel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An advert with its own link, or an SMS to a group of people. */
#[Fillable([
    'kind', 'name', 'channel', 'code', 'note', 'path', 'is_draft', 'starts_on', 'ends_on', 'role', 'area_id', 'class_level_id',
    'text_en', 'text_bn', 'sends_at', 'sent_at', 'recipients', 'created_by',
])]
class Campaign extends Model
{
    public const string LINK = 'link';

    public const string SMS = 'sms';

    /** @return HasMany<User, $this> People who registered after this campaign. */
    public function people(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<ClassLevel, $this> */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    public function link(): string
    {
        return config('ilm.site_url')."{$this->path}?k={$this->code}";
    }

    public function state(): string
    {
        $today = Placement::today();

        return match (true) {
            $this->sent_at !== null => 'sent',
            $this->is_draft => 'draft',
            $this->starts_on->gt($today) || $this->kind === self::SMS => 'scheduled',
            $this->ends_on?->lt($today) ?? false => 'ended',
            default => 'running',
        };
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class, 'is_draft' => 'boolean', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'sends_at' => 'datetime', 'sent_at' => 'datetime',
        ];
    }
}
