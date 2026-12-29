<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\OtpChallenge;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, OtpChallenge $otp): JsonResponse
    {
        $otp->start(OtpPurpose::Register, $request->phone(), $request->phone(), $request->account());

        return response()->json(['data' => ['next' => 'verify']]);
    }
}
