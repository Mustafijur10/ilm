<?php

namespace App\Models;

use App\Domain\Notifications\MessageChannel;
use App\Domain\Notifications\MessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Throwable;

/** Delivery log of SMS and email. Never holds a login code. */
#[Fillable(['user_id', 'fallback_for_id', 'event', 'channel', 'recipient', 'data', 'status', 'attempts', 'error', 'sent_at'])]
class MessageLog extends Model
{
    use MassPrunable;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function markSent(): void
    {
        $this->update(['status' => MessageStatus::Sent, 'sent_at' => now(), 'error' => null]);
    }

    public function markFailed(?Throwable $exception): void
    {
        $this->update([
            'status' => MessageStatus::Failed,
            'error' => Str::limit($exception?->getMessage() ?? 'Unknown', 250, ''),
        ]);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(180));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'status' => MessageStatus::class,
            'data' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
