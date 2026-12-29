<?php

namespace App\Domain\Notifications;

use App\Models\MessageLog;
use App\Models\User;

final class Notifier
{
    /**
     * Tells someone about an event in the app and by SMS. Call it inside the
     * transaction that made the change, so both are saved or neither is.
     *
     * @param  array<string, int|string>  $data  Values for the text. No secrets: it is stored.
     * @param  bool  $sms  Off for news that can wait until someone opens the app.
     */
    public function send(User $user, NoticeEvent $event, array $data = [], bool $sms = true): void
    {
        $user->notifications()->create(['event' => $event, 'data' => $data ?: null]);

        if ($sms) {
            $this->queue($user, $event, $data, MessageChannel::Sms, $user->phone);
        }
    }

    /**
     * For people without an account, such as those on a waitlist.
     *
     * @param  array<string, int|string>  $data
     */
    public function toPhone(string $phone, string $locale, NoticeEvent $event, array $data = []): void
    {
        $this->queue(null, $event, [...$data, 'locale' => $locale], MessageChannel::Sms, $phone);
    }

    /** The SMS did not arrive after every retry, so the same message goes by email. */
    public function fallBackToEmail(MessageLog $sms): void
    {
        $user = $sms->user;

        if ($user?->email !== null) {
            $this->queue(
                $user, NoticeEvent::from($sms->event), $sms->data ?? [], MessageChannel::Email, $user->email, $sms->id,
            );
        }
    }

    /** @param array<string, int|string> $data */
    private function queue(
        ?User $user,
        NoticeEvent $event,
        array $data,
        MessageChannel $channel,
        string $recipient,
        ?int $fallbackFor = null,
    ): void {
        $log = MessageLog::create([
            'user_id' => $user?->id,
            'fallback_for_id' => $fallbackFor,
            'event' => $event->value,
            'channel' => $channel,
            'recipient' => $recipient,
            'data' => $data ?: null,
            'status' => MessageStatus::Queued,
        ]);

        DeliverMessage::dispatch($log->id)->afterCommit();
    }
}
