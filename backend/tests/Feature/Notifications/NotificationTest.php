<?php

use App\Domain\Accounts\Enums\Role;
use App\Domain\Notifications\MessageChannel;
use App\Domain\Notifications\MessageStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Integrations\Sms\SmsSender;
use App\Mail\NoticeMail;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** An SMS company that is down for a number of tries. */
function brokenSms(int $failures = PHP_INT_MAX): object
{
    $sender = new class($failures) implements SmsSender
    {
        public int $calls = 0;

        public function __construct(private readonly int $failures) {}

        public function send(string $phone, string $message): void
        {
            if (++$this->calls <= $this->failures) {
                throw new RuntimeException('SMS company is down');
            }
        }
    };
    app()->instance(SmsSender::class, $sender);

    return $sender;
}

/** Runs the real queue worker, letting enough time pass for each retry. */
function workQueue(int $rounds): void
{
    foreach (range(1, $rounds) as $round) {
        test()->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0]);
        test()->travel(3)->minutes();
    }
}

beforeEach(function (): void {
    $this->guardian = person(Role::Guardian, ['name' => 'Farhana Akter', 'locale' => 'bn', 'email' => 'farhana@example.com']);
    $this->tell = fn () => app(Notifier::class)->send($this->guardian, NoticeEvent::AccountApproved);
});

it('reaches a person by SMS and in the app', function (): void {
    $sms = fakeSms();
    ($this->tell)();

    expect($sms->messages)->toHaveCount(1)
        ->and($sms->messages[0]['to'])->toBe($this->guardian->phone)
        ->and($sms->messages[0]['message'])->toContain('অনুমোদিত হয়েছে');
    $log = MessageLog::sole();
    expect($log->status)->toBe(MessageStatus::Sent)->and($log->attempts)->toBe(1)->and($log->sent_at)->not->toBeNull();

    // The website text follows the language the reader uses now.
    $this->actingAs($this->guardian)->getJson('/api/v1/notifications')
        ->assertJsonPath('data.0.title', 'Your account is approved')
        ->assertJsonPath('data.0.path', '/account/pending')
        ->assertJsonPath('data.0.read', false);
});

it('tries a failing SMS again and then succeeds', function (): void {
    config(['queue.default' => 'database']);
    Mail::fake();
    $sender = brokenSms(failures: 2);
    ($this->tell)();
    workQueue(3);

    $log = MessageLog::sole();
    expect($sender->calls)->toBe(3)->and($log->status)->toBe(MessageStatus::Sent)
        ->and($log->attempts)->toBe(3)->and($log->error)->toBeNull();
    Mail::assertNothingSent();
});

it('sends an email when the SMS fails every time', function (): void {
    config(['queue.default' => 'database']);
    Mail::fake();
    $sender = brokenSms();
    ($this->tell)();
    workQueue(4);

    [$sms, $email] = MessageLog::orderBy('id')->get()->all();
    expect($sender->calls)->toBe(3)
        ->and($sms->status)->toBe(MessageStatus::Failed)->and($sms->error)->toBe('SMS company is down')
        ->and($email->channel)->toBe(MessageChannel::Email)->and($email->status)->toBe(MessageStatus::Sent)
        ->and($email->fallback_for_id)->toBe($sms->id);
    Mail::assertSent(NoticeMail::class, 1);
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail): bool => $mail->hasTo('farhana@example.com') && $mail->locale === 'bn');
});

it('stops after the SMS when there is no email address', function (): void {
    config(['queue.default' => 'database']);
    $this->guardian->update(['email' => null]);
    brokenSms();
    ($this->tell)();
    workQueue(4);

    expect(MessageLog::sole()->status)->toBe(MessageStatus::Failed);
});

it('writes a readable email that links to the website', function (): void {
    $mail = new NoticeMail(NoticeEvent::VerificationApproved, $this->guardian, ['level' => 2]);

    $mail->assertHasSubject('You earned the “ID verified” badge');
    $mail->assertSeeInHtml('Hello Farhana Akter,');
    $mail->assertSeeInHtml('http://localhost:3000/teacher/verification');
});

it('says nothing when the change itself is undone', function (): void {
    $sms = fakeSms();

    try {
        DB::transaction(function (): void {
            ($this->tell)();
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
        // Expected.
    }

    expect($sms->messages)->toBeEmpty()->and($this->guardian->notifications()->count())->toBe(0);
});

it('logs a failed login code without the code, and never emails it', function (): void {
    Mail::fake();
    $sender = brokenSms();

    $this->postJson('/api/v1/auth/otp/send', ['login' => $this->guardian->phone])->assertOk();

    $log = MessageLog::sole();
    expect($sender->calls)->toBe(2)->and($log->status)->toBe(MessageStatus::Failed)
        ->and($log->event)->toBe('code')->and($log->data)->toBeNull();
    Mail::assertNothingOutgoing();
});

it('counts and clears unread messages, only your own', function (): void {
    fakeSms();
    ($this->tell)();
    ($this->tell)();
    $other = person(Role::Guardian);
    app(Notifier::class)->send($other, NoticeEvent::AccountApproved);
    $first = $this->guardian->notifications()->first()->id;

    $this->actingAs($this->guardian)->getJson('/api/v1/auth/me')->assertJsonPath('data.unread_notifications', 2);
    $this->postJson("/api/v1/notifications/{$first}/read")->assertNoContent();
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.unread_notifications', 1);
    $this->postJson('/api/v1/notifications/'.$other->notifications()->first()->id.'/read')->assertNotFound();
    $this->postJson('/api/v1/notifications/read')->assertNoContent();
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.unread_notifications', 0);
    expect($other->notifications()->whereNull('read_at')->count())->toBe(1);
});

it('is open while an account waits, but not to visitors or suspended people', function (): void {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $waiting = User::factory()->pending()->withRole(Role::Tutor)->create();
    $this->actingAs($waiting)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs(person(Role::Tutor, ['status' => 'suspended']))->getJson('/api/v1/notifications')->assertForbidden();
});
