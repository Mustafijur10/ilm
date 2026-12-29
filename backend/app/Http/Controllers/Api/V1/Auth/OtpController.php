<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Accounts\Login;
use App\Domain\Accounts\OtpChallenge;
use App\Domain\Accounts\Registration;
use App\Domain\Classes\Enrolments;
use App\Domain\Consultancy\Bookings;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Models\Classroom;
use App\Models\Consultant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OtpController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments, private readonly FirstLogin $logins) {}

    /** Lets a reloaded page continue where the visitor was. */
    public function show(Request $request, OtpChallenge $otp): JsonResponse
    {
        return response()->json(['data' => [
            'challenge' => $otp->current(),
            'can_reset_password' => PasswordController::resetUserId($request) !== null,
        ]]);
    }

    public function resend(OtpChallenge $otp): JsonResponse
    {
        $otp->resend();

        return response()->json(['data' => ['challenge' => $otp->current()]]);
    }

    public function verify(Request $request, OtpChallenge $otp, Login $login, Registration $registration): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);

        ['purpose' => $purpose, 'phone' => $phone, 'data' => $data] = $otp->verify($request->string('code')->value());

        if ($purpose === OtpPurpose::Register) {
            return $this->loggedIn($login->complete($registration->create($phone, $data), false));
        }

        if ($purpose === OtpPurpose::StaffLogin) {
            return $this->loggedIn($login->finishStaff($data['user_id'], $data['password_version']));
        }

        $user = $phone === null ? null : User::firstWhere('phone', $phone);

        if ($purpose === OtpPurpose::Join && ! $user?->isStaff()) {
            return isset($data['consultant_id']) ? $this->book($phone, $data, $user, $login) : $this->join($phone, $data, $user, $login);
        }

        if ($user === null || $user->isStaff()) {
            throw new ApiException('code_expired');
        }

        if ($purpose === OtpPurpose::ResetPassword) {
            PasswordController::allowReset($request, $user);

            return response()->json(['data' => ['next' => 'reset_password']]);
        }

        if ($user->phone_verified_at === null) {
            $user->update(['phone_verified_at' => now()]);
        }

        return $this->loggedIn($login->complete($user, true));
    }

    /**
     * Joins a class with a confirmed phone. New people get a student account.
     *
     * @param  array<string, mixed>  $data
     */
    private function join(string $phone, array $data, ?User $user, Login $login): JsonResponse
    {
        $classroom = Classroom::findOrFail($data['classroom_id']);
        [$user, $path] = DB::transaction(function () use ($phone, $data, $user, $classroom): array {
            $new = $user === null;
            $user ??= $this->logins->createStudent($phone, [
                'name' => $data['student_name'], 'email' => $data['email'] ?? null, 'gender' => $data['gender'] ?? null, 'locale' => $data['locale'],
            ]);
            [$enrolment, $order] = $this->enrolments->join($user, $classroom, $data, $data['trial']);

            if ($new) {
                $user->studentProfile()->create(['class_level_id' => $data['class_level_id'] ?? null, 'guardian_phone' => $data['guardian_phone'] ?? null]);
            }

            // A trial costs nothing, so the login is sent now instead of after the payment.
            if ($data['trial']) {
                $this->logins->send($user, $classroom->title);
            }

            return [$user, ClassroomController::nextPage($enrolment, $order)];
        });

        if ($user->phone_verified_at === null) {
            $user->update(['phone_verified_at' => now()]);
        }

        return response()->json(['data' => ['next' => 'open', 'path' => $path, 'user' => new CurrentUserResource($login->complete($user, false))]]);
    }

    /**
     * Books an expert with a confirmed phone. New people get a student account.
     *
     * @param  array<string, mixed>  $data
     */
    private function book(string $phone, array $data, ?User $user, Login $login): JsonResponse
    {
        [$user, $order] = DB::transaction(function () use ($phone, $data, $user): array {
            $new = $user === null;
            $user ??= $this->logins->createStudent($phone, ['name' => $data['name'], 'email' => $data['email'], 'locale' => $data['locale']]);

            if ($new) {
                $user->studentProfile()->create();
            }

            return [$user, app(Bookings::class)->book($user, Consultant::findOrFail($data['consultant_id']), [
                ...$data, 'topic' => $data['topic'] === null ? null : decrypt($data['topic']),
            ])];
        });

        if ($user->phone_verified_at === null) {
            $user->update(['phone_verified_at' => now()]);
        }

        return response()->json(['data' => ['next' => 'open', 'path' => "/checkout/{$order->reference}", 'user' => new CurrentUserResource($login->complete($user, false))]]);
    }

    private function loggedIn(User $user): JsonResponse
    {
        return response()->json(['data' => ['next' => 'home', 'user' => new CurrentUserResource($user)]]);
    }
}
