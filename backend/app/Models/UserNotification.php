<?php

namespace App\Models;

use App\Domain\Notifications\NoticeEvent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message inside the website. The text is made when it is read, in the reader's language. */
#[Fillable(['user_id', 'event', 'data', 'read_at'])]
class UserNotification extends Model
{
    use MassPrunable;

    protected $table = 'notifications';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYear());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['event' => NoticeEvent::class, 'data' => 'array', 'read_at' => 'datetime'];
    }
}
