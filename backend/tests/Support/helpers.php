<?php

use App\Domain\Accounts\Enums\Role;
use App\Integrations\Sms\SmsSender;
use App\Models\Area;
use App\Models\User;

/** Collects SMS in memory instead of sending them. */
final class SmsInbox implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $messages = [];

    public function send(string $phone, string $message): void
    {
        $sms = ['to' => $phone, 'message' => $message];

        // One test makes many requests in one process, and Laravel repeats earlier
        // after-response work each time. On a server every request runs once.
        if (! in_array($sms, $this->messages, true)) {
            $this->messages[] = $sms;
        }
    }

    public function lastCode(): string
    {
        preg_match('/\d{6}/', end($this->messages)['message'] ?? '', $match);

        return $match[0] ?? throw new RuntimeException('No code was sent.');
    }
}

function fakeSms(): SmsInbox
{
    $inbox = new SmsInbox;
    app()->instance(SmsSender::class, $inbox);

    return $inbox;
}

function person(Role $role, array $attributes = []): User
{
    return User::factory()->withRole($role)->create($attributes);
}

function areaId(string $slug): int
{
    return Area::where('slug', $slug)->value('id');
}

/** A code that is certainly not the real one. */
function wrongCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

/** @return array<string, mixed> */
function registration(array $changes = []): array
{
    return [
        'role' => 'guardian',
        'name' => 'Farhana Akter',
        'phone' => '01712345421',
        'email' => 'farhana@example.com',
        'area_id' => areaId('mirpur-10'),
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'terms' => true,
        ...$changes,
    ];
}
