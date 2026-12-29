<?php

namespace App\Http\Middleware;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every business API: approved, not suspended, own password set.
 * With "waiting", people may also prepare their profile before approval; with
 * "first", also before they replaced their temporary password.
 */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next, string ...$also): Response
    {
        $user = $request->user();

        $allowed = in_array('waiting', $also, true)
            ? [AccountStatus::Active, ...AccountStatus::waiting()]
            : [AccountStatus::Active];

        if (! in_array($user->status, $allowed, true)) {
            throw new ApiException('account_not_active', 403);
        }

        if ($user->must_change_password && ! in_array('first', $also, true)) {
            throw new ApiException('password_change_required', 403);
        }

        return $next($request);
    }
}
