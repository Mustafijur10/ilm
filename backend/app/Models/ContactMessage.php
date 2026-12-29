<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'name', 'phone', 'role', 'topic', 'message', 'locale', 'note', 'answered_at', 'answered_by'])]
class ContactMessage extends Model
{
    public const array ROLES = ['guardian', 'tutor', 'family', 'school'];

    public const array TOPICS = ['find_tutor', 'fees', 'replacement', 'partnership', 'other'];

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }
}
