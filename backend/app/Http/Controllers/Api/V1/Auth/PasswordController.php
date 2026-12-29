<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\LoginLock;
use App\Domain\Accounts\OtpChallenge;
use App\Domain\Accounts\Passwords;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    private const string RESET_KEY = 'password_reset';

    private const int RESET_MINUTES = 10;

    /** Staff cannot reset by phone alone; an administrator issues a new password. */
    public function forgot(Request $request, OtpChallenge $otp): JsonResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:190']]);
        $user = User::findByLogin($data['login']);
        $allowed = $user !== null && ! $user->isStaff();

        $otp->start(OtpPurpose::ResetPassword, $data['login'], $allowed ? $user->phone : null);

        return response()->json(['data' => ['next' => 'verify']]);
    }

    public function reset(Request $request, Passwords $passwords): Response
    {
        $userId = self::resetUserId($request) ?? throw new ApiException('reset_expired');
        $data = $request->validate(['password' => ['required', 'string', 'confirmed', Password::defaults()]]);

        $user = User::findOrFail($userId);
        $passwords->change($user, $data['password'], 'reset');
        (new LoginLock($user, $user->phone))->clear();

        $request->session()->forget(self::RESET_KEY);
        $request->session()->regenerate();

        return response()->noContent();
    }

    /** Replaces the temporary password at first login. */
    public function first(Request $request, Passwords $passwords): CurrentUserResource
    {
        $user = $request->user();

        if (! $user->must_change_password) {
            throw new ApiException('password_already_set', 409);
        }

        $data = $request->validate(['password' => ['required', 'string', 'confirmed', Password::defaults()]]);
        $passwords->change($user, $data['password'], 'first_set');

        return new CurrentUserResource($user);
    }

    /** From the account page, by somebody who knows the old one. */
    public function update(Request $request, Passwords $passwords): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);
        $passwords->change($request->user(), $data['password'], 'changed');

        return response()->noContent();
    }

    public static function allowReset(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::RESET_KEY, [
            'user_id' => $user->id,
            'until' => now()->addMinutes(self::RESET_MINUTES)->timestamp,
        ]);
    }

    public static function resetUserId(Request $request): ?int
    {
        $reset = $request->session()->get(self::RESET_KEY);

        return $reset !== null && $reset['until'] > now()->timestamp ? $reset['user_id'] : null;
    }
}
