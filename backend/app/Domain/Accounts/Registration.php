<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Attribution;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class Registration
{
    public function __construct(private Settings $settings, private Attribution $attribution) {}

    /**
     * Runs only after the phone number is confirmed, so nobody can take
     * another person's number.
     *
     * @param  array<string, mixed>  $data  Checked by RegisterRequest; the password is already hashed.
     */
    public function create(string $phone, array $data): User
    {
        if (User::where('phone', $phone)->exists()) {
            throw new ApiException('already_registered', 409);
        }

        try {
            return DB::transaction(function () use ($phone, $data): User {
                $role = Role::from($data['role']);
                $approved = ! $this->needsApproval($role, $data['area_id']);
                $user = User::create([
                    ...collect($data)->except('role')->all(),
                    'phone' => $phone,
                    'phone_verified_at' => now(),
                    'status' => $approved ? AccountStatus::Active : AccountStatus::PendingReview,
                    'approved_at' => $approved ? now() : null,
                    'password_set_at' => now(),
                    'terms_accepted_at' => now(),
                    'registration_ip' => request()->ip(),
                ]);
                $user->assignRole($role);
                $this->attribution->stamp($user);

                AuditLog::record('account.registered', $user, ['role' => $role->value, 'auto_approved' => $approved], $user->id);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Someone took the number or email while the code was being typed.
            throw new ApiException(
                User::where('phone', $phone)->exists() ? 'already_registered' : 'email_taken',
                409,
            );
        }
    }

    private function needsApproval(Role $role, ?int $areaId): bool
    {
        // Nobody can find an expert before staff checked the profile and the papers.
        if ($role === Role::Consultant || ! $this->settings->get("registration.approve_{$role->value}")) {
            return false;
        }

        return ! ($role === Role::Guardian
            && $this->settings->get('registration.auto_approve_guardian')
            && Area::whereKey($areaId)->where('is_live', true)->exists());
    }
}
