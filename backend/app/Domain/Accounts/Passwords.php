<?php

namespace App\Domain\Accounts;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

final class Passwords
{
    /**
     * Sanctum compares each session with the current password, so changing it
     * logs out every other device. The new token does the same for "keep me
     * logged in" cookies.
     */
    public function change(User $user, string $password, string $reason): void
    {
        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'first_password' => null,
            'password_set_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        AuditLog::record("password.{$reason}", $user, actorId: $user->id);
    }
}
