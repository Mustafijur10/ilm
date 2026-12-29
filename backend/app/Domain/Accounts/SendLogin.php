<?php

namespace App\Domain\Accounts;

use App\Domain\Notifications\MessageStatus;
use App\Domain\Settings\Settings;
use App\Integrations\Sms\SmsSender;
use App\Models\MessageLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** The password is in the (encrypted) job only, never in the message log. */
final class SendLogin implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const string EVENT = 'login';

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [20, 60];

    public function __construct(private readonly int $logId, private readonly string $password, private readonly string $class) {}

    public function handle(SmsSender $sms, Settings $settings): void
    {
        $log = MessageLog::with('user')->find($this->logId);

        if ($log?->user === null || $log->status !== MessageStatus::Queued) {
            return;
        }

        $log->increment('attempts');
        $locale = $log->user->locale === 'en' ? 'en' : 'bn';
        $sms->send($log->recipient, strtr($settings->get("logins.student_sms_{$locale}"), [
            '[class]' => $this->class,
            '[mobile]' => str_starts_with($log->recipient, '+88') ? substr($log->recipient, 3) : $log->recipient,
            '[password]' => $this->password,
        ]));
        $log->markSent();
    }

    /** Staff see it on "Enrolments & logins" and call the person. */
    public function failed(?Throwable $exception): void
    {
        MessageLog::find($this->logId)?->markFailed($exception);
    }
}
