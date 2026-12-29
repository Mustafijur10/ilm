<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\Login;
use App\Domain\Accounts\OtpChallenge;
use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function store(Request $request, Login $login): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['boolean'],
        ]);

        $user = $login->withPassword($data['login'], $data['password'], $request->boolean('remember'));

        return response()->json(['data' => $user === null
            ? ['next' => 'verify']
            : ['next' => 'home', 'user' => new CurrentUserResource($user)],
        ]);
    }

    /** Sends a login code. Staff always need their password, so none is sent to them. */
    public function code(Request $request, OtpChallenge $otp): JsonResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:190']]);
        $user = User::findByLogin($data['login']);
        $allowed = $user !== null && ! $user->isStaff();

        $otp->start(OtpPurpose::Login, $data['login'], $allowed ? $user->phone : null);

        return response()->json(['data' => ['next' => 'verify']]);
    }

    public function me(Request $request): CurrentUserResource
    {
        return new CurrentUserResource($request->user());
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
