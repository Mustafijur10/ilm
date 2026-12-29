<?php

namespace App\Domain\Accounts;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Five wrong passwords stop password login for 15 minutes. */
final readonly class LoginLock
{
    private string $key;

    /** Unknown logins are counted too, so a lock does not reveal an account. */
    public function __construct(?User $user, string $login)
    {
        $this->key = hash('sha256', $user ? "user|{$user->id}" : 'login|'.mb_strtolower(trim($login)));
    }

    public function check(): void
    {
        $until = Cache::get("login-lock:{$this->key}");

        if ($until !== null) {
            throw new ApiException('login_locked', 429, ['retry_after' => max(1, $until - now()->timestamp)]);
        }
    }

    /** Returns true when this attempt caused the lock. */
    public function fail(): bool
    {
        $seconds = config('ilm.login.lock_minutes') * 60;

        if (RateLimiter::hit("login-fail:{$this->key}", $seconds) < config('ilm.login.attempts')) {
            return false;
        }

        Cache::put("login-lock:{$this->key}", now()->timestamp + $seconds, $seconds);
        RateLimiter::clear("login-fail:{$this->key}");

        return true;
    }

    public function clear(): void
    {
        RateLimiter::clear("login-fail:{$this->key}");
        Cache::forget("login-lock:{$this->key}");
    }
}
