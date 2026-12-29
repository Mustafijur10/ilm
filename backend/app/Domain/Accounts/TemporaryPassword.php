<?php

namespace App\Domain\Accounts;

use App\Models\User;
use Illuminate\Support\Str;
use Random\Randomizer;

/** 8 characters, works once, for 24 hours, and must be replaced at first login. */
final class TemporaryPassword
{
    /** Easily confused characters (0/O, 1/l/I) are left out. */
    private const string LETTERS = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    private const string DIGITS = '23456789';

    public function issue(User $user): string
    {
        $password = $this->generate();

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addHours(config('ilm.temporary_password_hours')),
            'remember_token' => Str::random(60),
        ])->save();

        return $password;
    }

    public static function isWaiting(User $user): bool
    {
        return $user->must_change_password && $user->temporary_password_expires_at !== null;
    }

    /** Makes the password unusable. False when another login used it first. */
    public function burn(User $user): bool
    {
        $used = User::query()
            ->whereKey($user->id)
            ->where('password', $user->password)
            ->update([
                'password' => bcrypt(Str::random(40)),
                'temporary_password_expires_at' => null,
            ]);

        $user->refresh();

        return $used === 1;
    }

    public function generate(): string
    {
        $characters = [
            self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
            self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
        ];

        while (count($characters) < 8) {
            $characters[] = self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return implode('', new Randomizer()->shuffleArray($characters));
    }
}
