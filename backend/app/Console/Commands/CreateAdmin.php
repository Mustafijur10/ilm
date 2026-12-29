<?php

namespace App\Console\Commands;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Accounts\TemporaryPassword;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('ilm:create-admin {phone : Mobile number} {name : Full name}')]
#[Description('Create a super admin, or give an existing staff member a new temporary password')]
class CreateAdmin extends Command
{
    public function handle(TemporaryPassword $temporaryPassword): int
    {
        $phone = PhoneNumber::normalize($this->argument('phone'));

        if ($phone === null) {
            $this->error('This is not a valid mobile number.');

            return self::FAILURE;
        }

        $user = User::firstWhere('phone', $phone);

        if ($user !== null && ! $user->isStaff()) {
            $this->error('This number belongs to a normal account. Use another number for staff.');

            return self::FAILURE;
        }

        $password = DB::transaction(function () use ($user, $phone, $temporaryPassword): string {
            if ($user === null) {
                $user = User::create([
                    'name' => $this->argument('name'),
                    'phone' => $phone,
                    'password' => Str::random(40),
                    'status' => AccountStatus::Active,
                    'approved_at' => now(),
                ]);
                $user->assignRole(Role::SuperAdmin);
                AuditLog::record('staff.created', $user, ['role' => Role::SuperAdmin->value]);
            }

            AuditLog::record('staff.temporary_password', $user);

            return $temporaryPassword->issue($user);
        });

        $this->info("Log in at /admin/login with {$phone}");
        $this->line("Temporary password (works once, for 24 hours): {$password}");

        return self::SUCCESS;
    }
}
