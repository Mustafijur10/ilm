<?php

namespace App\Domain\Notifications;

use App\Integrations\Sms\SmsSender;
use App\Mail\NoticeMail;
use App\Models\MessageLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one logged message. Carries only its number, so the queue holds no personal data. */
final class DeliverMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> Seconds to wait before the second and the third try. */
    public array $backoff = [30, 120];

    public function __construct(private readonly int $logId) {}

    public function handle(SmsSender $sms): void
    {
        $log = MessageLog::with('user')->find($this->logId);

        if ($log === null || $log->status !== MessageStatus::Queued) {
            return;
        }

        $log->increment('attempts');
        $user = $log->user;
        $event = NoticeEvent::from($log->event);
        $data = $log->data ?? [];
        $locale = $user->locale ?? $data['locale'];

        match ($log->channel) {
            MessageChannel::Sms => $sms->send($log->recipient, $event->text('sms', $user, $data, $locale)),
            MessageChannel::Email => Mail::to($log->recipient)->locale($locale)->send(new NoticeMail($event, $user, $data)),
        };

        $log->markSent();
    }

    /** Runs once, after the last try. */
    public function failed(?Throwable $exception): void
    {
        $log = MessageLog::with('user')->find($this->logId);

        if ($log === null || $log->status !== MessageStatus::Queued) {
            return;
        }

        $log->markFailed($exception);

        if ($log->channel === MessageChannel::Sms) {
            app(Notifier::class)->fallBackToEmail($log);
        }
    }
}
