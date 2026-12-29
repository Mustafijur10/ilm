<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

final readonly class Login
{
    public function __construct(
        private OtpChallenge $otp,
        private TemporaryPassword $temporaryPassword,
    ) {}

    /** Returns null when staff still have to enter an SMS code. */
    public function withPassword(string $login, string $password, bool $remember): ?User
    {
        $user = User::findByLogin($login);
        $lock = new LoginLock($user, $login);
        $lock->check();

        // Hash something even without an account, so both take equally long.
        $correct = $user !== null
            ? Hash::check($password, $user->password)
            : ! Hash::make($password);

        if (! $correct) {
            if ($lock->fail()) {
                AuditLog::record('login.locked', $user);
            }
            throw new ApiException('invalid_credentials');
        }

        if ($user->status === AccountStatus::Suspended) {
            throw new ApiException('account_suspended', 403);
        }

        $temporary = TemporaryPassword::isWaiting($user);

        if ($temporary && $user->temporary_password_expires_at->isPast()) {
            throw new ApiException('temporary_password_expired');
        }

        $lock->clear();

        if ($user->isStaff()) {
            $this->otp->start(OtpPurpose::StaffLogin, $user->phone, $user->phone, [
                'user_id' => $user->id,
                'password_version' => $this->passwordVersion($user),
            ]);

            return null;
        }

        return $this->complete($user, $remember, $temporary);
    }

    /** Staff who already passed the password step and then entered their code. */
    public function finishStaff(int $userId, string $passwordVersion): User
    {
        $user = User::find($userId);

        if ($user === null || ! hash_equals($passwordVersion, $this->passwordVersion($user))) {
            throw new ApiException('code_expired');
        }

        AuditLog::record('login.staff', $user, actorId: $user->id);

        return $this->complete($user, false, TemporaryPassword::isWaiting($user));
    }

    public function complete(User $user, bool $remember, bool $usedTemporaryPassword = false): User
    {
        if ($user->status === AccountStatus::Suspended) {
            throw new ApiException('account_suspended', 403);
        }

        if ($usedTemporaryPassword && ! $this->temporaryPassword->burn($user)) {
            throw new ApiException('invalid_credentials');
        }

        // Regenerates the session id as well.
        Auth::guard('web')->login($user, $remember);

        return $user;
    }

    private function passwordVersion(User $user): string
    {
        return hash_hmac('sha256', $user->password, (string) config('app.key'));
    }
}
