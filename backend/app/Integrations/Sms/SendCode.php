<?php

namespace App\Integrations\Sms;

use App\Domain\Notifications\MessageChannel;
use App\Domain\Notifications\MessageStatus;
use App\Models\MessageLog;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Sends a login code after the response, so its speed does not reveal whether
 * an account exists. Codes skip the queue: they must arrive at once and may not
 * be stored. They never go by email, because we have not confirmed that address.
 */
final class SendCode
{
    use Dispatchable;

    public function __construct(
        private readonly string $phone,
        private readonly string $message,
    ) {}

    public function handle(SmsSender $sender): void
    {
        $log = MessageLog::create([
            'event' => 'code', 'channel' => MessageChannel::Sms, 'recipient' => $this->phone, 'status' => MessageStatus::Queued,
        ]);

        foreach ([1, 2] as $try) {
            $log->increment('attempts');

            try {
                $sender->send($this->phone, $this->message);
                $log->markSent();

                return;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $log->markFailed($exception);
    }
}
