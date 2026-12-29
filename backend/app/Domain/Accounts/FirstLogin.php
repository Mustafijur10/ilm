<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Attribution;
use App\Domain\Notifications\MessageChannel;
use App\Domain\Notifications\MessageStatus;
use App\Models\AuditLog;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Students do not register: they join a class, confirm their phone and pay.
 * The payment sends them a temporary password.
 */
final readonly class FirstLogin
{
    public function __construct(private TemporaryPassword $temporary, private Attribution $attribution) {}

    /**
     * The phone number is already confirmed.
     *
     * @param  array{name: string, email?: string|null, gender?: string|null, locale: string}  $data
     */
    public function createStudent(string $phone, array $data): User
    {
        return $this->create(Role::Student, $phone, $data);
    }

    /**
     * Staff enrol a family after a trial class on this number.
     *
     * @param  array{name: string, email?: string|null, locale: string}  $data
     */
    public function createFamily(string $phone, array $data): User
    {
        return $this->create(Role::Family, $phone, $data);
    }

    /** @param array{name: string, locale: string} $data */
    public function createConsultant(string $phone, array $data): User
    {
        return $this->create(Role::Consultant, $phone, $data);
    }

    /** @param array<string, string|null> $data */
    private function create(Role $role, string $phone, array $data): User
    {
        $email = $data['email'] ?? null;
        $password = $this->temporary->generate();
        $user = new User([
            ...$data,
            'phone' => $phone,
            // Somebody else's address is not worth an error here: the phone is the username.
            'email' => $email === null || User::where('email', $email)->exists() ? null : $email,
            'phone_verified_at' => now(),
            'password' => $password,
            'status' => AccountStatus::Active,
            'approved_at' => now(),
            'terms_accepted_at' => now(),
            'registration_ip' => request()->ip(),
        ]);
        // Kept encrypted until it is sent, so the visitor stays logged in while paying.
        $user->forceFill(['first_password' => $password])->save();
        $user->assignRole($role);
        $this->attribution->stamp($user);
        AuditLog::record('account.registered', $user, ['role' => $role->value, 'auto_approved' => true], $user->id);

        return $user->refresh();
    }

    /** False for people who already have a login. */
    public function send(User $user, ?string $class): bool
    {
        $password = $user->first_password;

        if ($password === null) {
            return false;
        }

        $user->forceFill([
            'first_password' => null,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addHours(config('ilm.temporary_password_hours')),
        ])->save();
        $this->queue($user, $password, $class);

        return true;
    }

    /** Staff send a new password: the old one was lost or too old. */
    public function sendAgain(User $user, ?string $class): void
    {
        $password = $this->temporary->issue($user);
        $user->forceFill(['first_password' => null])->save();
        AuditLog::record('login.sent_again', $user);
        $this->queue($user, $password, $class);
    }

    /** Passwords of people who never paid are not kept. */
    public function forgetUnused(): void
    {
        User::whereNotNull('first_password')->where('created_at', '<', now()->subDays(10))->update(['first_password' => null]);
    }

    private function queue(User $user, string $password, ?string $class): void
    {
        $user->forceFill(['login_sent_at' => now()])->save();
        $log = MessageLog::create([
            'user_id' => $user->id, 'event' => SendLogin::EVENT, 'channel' => MessageChannel::Sms, 'recipient' => $user->phone, 'status' => MessageStatus::Queued,
        ]);
        SendLogin::dispatch($log->id, $password, Str::limit($class ?? 'ILM', 40))->afterCommit();
    }
}
