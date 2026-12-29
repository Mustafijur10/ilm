<?php

namespace App\Mail;

use App\Domain\Notifications\NoticeEvent;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class NoticeMail extends Mailable
{
    /** @param array<string, int|string> $data */
    public function __construct(
        private readonly NoticeEvent $event,
        private readonly User $user,
        private readonly array $data,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->event->text('title', $this->user, $this->data));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.notice', with: [
            'greeting' => __('notices.greeting', ['name' => $this->user->name]),
            'body' => $this->event->text('body', $this->user, $this->data),
            'url' => config('ilm.site_url').$this->event->path($this->user, $this->data),
        ]);
    }
}
