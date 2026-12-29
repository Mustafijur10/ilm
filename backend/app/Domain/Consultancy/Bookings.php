<?php

namespace App\Domain\Consultancy;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Payments\Orders\Share;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Consultant;
use App\Models\ConsultBooking;
use App\Models\ConsultDispute;
use App\Models\ConsultMessage;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A time is held while the client pays. ILM keeps the money until the session took place;
 * then the expert's part is booked. Every change of times locks the expert first, so two
 * people never get the same time.
 */
final readonly class Bookings implements Sale
{
    /** How long after the planned end a session is settled. */
    public const int SETTLE_MINUTES = 15;

    private const int MOST_MOVES = 2;

    private const int REMIND_MINUTES = 30;

    public function __construct(
        private Orders $orders,
        private Ledger $ledger,
        private Settings $settings,
        private Notifier $notifier,
        private Slots $slots,
        private FirstLogin $firstLogin,
    ) {}

    /** @param array{kind: string, mode: string, starts_at: string, topic?: string|null} $data */
    public function book(User $user, Consultant $consultant, array $data): Order
    {
        if ($user->isStaff() || $user->id === $consultant->user_id) {
            throw new ApiException('other_account', 409);
        }

        if (! in_array($user->status, [AccountStatus::Active, ...AccountStatus::waiting()], true)) {
            throw new ApiException('account_not_active', 403);
        }

        return DB::transaction(function () use ($user, $consultant, $data): Order {
            $consultant = $this->lock($consultant->id);
            $kind = collect($this->slots->kinds($consultant, $user))->firstWhere('kind', $data['kind']) ?? throw new ApiException('slot_taken', 409);
            // Whoever changes their mind before paying does not block two times.
            $waiting = $consultant->bookings()->where('user_id', $user->id)->where('status', 'held')->get();
            $waiting->each(fn (ConsultBooking $booking) => $this->dropHeld($booking));
            $starts = $this->needsFree($consultant, $data['starts_at'], $kind['minutes']);

            if (! in_array($data['mode'], $consultant->modes, true)) {
                throw new ApiException('slot_taken', 409);
            }

            $until = now()->addMinutes($this->settings->get('consult.hold_minutes'));
            $booking = $consultant->bookings()->create([
                ...$kind, 'user_id' => $user->id, 'consult_category_id' => $consultant->consult_category_id, 'mode' => $data['mode'], 'starts_at' => $starts,
                'topic' => $data['topic'] ?? null, 'commission_percent' => $consultant->category->commission_percent, 'status' => 'held', 'held_until' => $until,
            ]);

            // Finance staff see the titles of orders, so they do not say what it is about.
            return $this->orders->open(
                $user, OrderKind::Consultation, $booking->id,
                ['en' => "Private session {$booking->reference()}", 'bn' => "ব্যক্তিগত সেশন {$booking->reference()}"],
                ['en' => "{$kind['minutes']} min", 'bn' => "{$kind['minutes']} মিনিট"], $kind['price_minor'], until: $until,
            );
        });
    }

    public function canDeliver(Order $order): bool
    {
        $booking = ConsultBooking::findOrFail($order->item_id);
        $consultant = $this->lock($booking->consultant_id, false);
        $booking->refresh();

        // A payment can arrive after the time was given free. It counts when nobody else took it.
        return $booking->status === 'held' && $booking->starts_at->isFuture()
            && ! $consultant->bookings()->busy()->whereKeyNot($booking->id)->where('starts_at', '<', $booking->endsAt())
                ->whereRaw('date_add(starts_at, interval minutes minute) > ?', [$booking->starts_at])->exists();
    }

    public function paid(Order $order): void
    {
        $booking = ConsultBooking::with(['user', 'consultant.user'])->lockForUpdate()->findOrFail($order->item_id);
        $booking->update(['status' => 'confirmed', 'held_until' => null]);
        $this->firstLogin->send($booking->user, null);
        $this->tellBoth($booking, NoticeEvent::ConsultConfirmed);
    }

    public function refunded(Order $order, bool $full): void
    {
        if ($full) {
            ConsultBooking::whereKey($order->item_id)->where('status', 'confirmed')->update(['status' => 'cancelled', 'cancelled_by' => 'staff', 'finished_at' => now()]);
        }
    }

    public function split(Order $order, int $amountMinor): array
    {
        $booking = ConsultBooking::with('consultant')->findOrFail($order->item_id);

        return $booking->released_at === null ? [new Share(Account::ConsultHeld, $amountMinor)] : $this->parts($booking, $amountMinor);
    }

    public function path(Order $order): string
    {
        return '/consultations';
    }

    /** By the client in time, or by the expert at any time. The whole fee goes back. */
    public function cancel(ConsultBooking $booking, bool $byExpert, Refunds $refunds): void
    {
        DB::transaction(function () use ($booking, $byExpert, $refunds): void {
            $this->lock($booking->consultant_id, false);
            $booking = ConsultBooking::with(['user', 'consultant.user'])->lockForUpdate()->findOrFail($booking->id);

            if ($booking->status === 'held') {
                $this->dropHeld($booking);

                return;
            }

            $this->mustBeAhead($booking);

            if (! $byExpert && ! $this->isEarly($booking)) {
                throw new ApiException('consult_too_late', 409);
            }

            $booking->update(['status' => 'cancelled', 'cancelled_by' => $byExpert ? 'expert' : 'client', 'finished_at' => now()]);
            $refunds->returnAll($this->order($booking), $byExpert ? 'expert_cancelled' : 'client_cancelled');
            $this->tellBoth($booking, NoticeEvent::ConsultCancelled);
        });
    }

    public function move(ConsultBooking $booking, string $starts): void
    {
        DB::transaction(function () use ($booking, $starts): void {
            $consultant = $this->lock($booking->consultant_id);
            $booking = ConsultBooking::with(['user', 'consultant.user'])->lockForUpdate()->findOrFail($booking->id);
            $this->mustBeAhead($booking);

            if (! $this->isEarly($booking)) {
                throw new ApiException('consult_too_late', 409);
            }

            if ($booking->moves >= self::MOST_MOVES) {
                throw new ApiException('moved_enough', 409);
            }

            $moment = $this->needsFree($consultant, $starts, $booking->minutes, $booking);
            $booking->update(['moved_from' => $booking->starts_at, 'starts_at' => $moment, 'moves' => $booking->moves + 1, 'reminded_at' => null]);
            $this->tellBoth($booking, NoticeEvent::ConsultMoved);
        });
    }

    /** May the client still cancel or move it? */
    public function isEarly(ConsultBooking $booking): bool
    {
        return $booking->starts_at->subHours($this->settings->get('consult.cancel_hours'))->isFuture();
    }

    /** The session is over: who came decides who gets the money. */
    public function finish(ConsultBooking $booking, Refunds $refunds): void
    {
        DB::transaction(function () use ($booking, $refunds): void {
            $booking = ConsultBooking::with(['user', 'consultant.user'])->lockForUpdate()->findOrFail($booking->id);

            if ($booking->status !== 'confirmed') {
                return;
            }

            if ($booking->expert_joined_at === null) {
                $booking->update(['status' => 'expert_missed', 'finished_at' => now()]);
                $refunds->returnAll($this->order($booking), 'expert_missed');
                $this->notifier->send($booking->user, NoticeEvent::ConsultMissed, $this->facts($booking));

                return;
            }

            $booking->update(['status' => $booking->client_joined_at === null ? 'no_show' : 'completed', 'finished_at' => now()]);
            $this->release($booking);
        });
    }

    /** Runs every few minutes: reminders, sessions that are over, and old chats. */
    public function run(Refunds $refunds): void
    {
        ConsultBooking::where('status', 'confirmed')->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes(self::REMIND_MINUTES)])->eachById(fn (ConsultBooking $booking) => rescue(fn () => DB::transaction(function () use ($booking): void {
                if (ConsultBooking::whereKey($booking->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                    $this->tellBoth($booking->load(['user', 'consultant.user']), NoticeEvent::ConsultSoon);
                }
            })));
        ConsultBooking::where('status', 'confirmed')->whereRaw('date_add(starts_at, interval minutes + ? minute) < ?', [self::SETTLE_MINUTES, now()])
            ->eachById(fn (ConsultBooking $booking) => rescue(fn () => $this->finish($booking, $refunds)));
        ConsultBooking::where('status', 'held')->where('held_until', '<', now()->subDay())
            ->eachById(fn (ConsultBooking $booking) => $this->dropHeld($booking));
        ConsultMessage::where('created_at', '<', now()->subDays($this->settings->get('consult.chat_days')))->delete();
    }

    public function rate(ConsultBooking $booking, int $rating, ?string $comment): void
    {
        DB::transaction(function () use ($booking, $rating, $comment): void {
            $consultant = $this->lock($booking->consultant_id, false);

            if (ConsultBooking::whereKey($booking->id)->where('status', 'completed')->whereNull('rating')->update(['rating' => $rating, 'comment' => $comment]) === 0) {
                throw new ApiException('review_not_open', 409);
            }

            $rated = $consultant->bookings()->whereNotNull('rating');
            $consultant->update(['rating' => round((float) $rated->avg('rating'), 2), 'review_count' => $rated->count()]);
        });
    }

    public function complain(ConsultBooking $booking, bool $byExpert, string $reason, ?string $detail): ConsultDispute
    {
        return DB::transaction(function () use ($booking, $byExpert, $reason, $detail): ConsultDispute {
            $booking = ConsultBooking::lockForUpdate()->findOrFail($booking->id);
            $started = in_array($booking->status, ['confirmed', 'completed', 'no_show'], true) && $booking->starts_at->isPast();

            if (! $started || $booking->starts_at->lt(now()->subDays(14)) || $booking->disputes()->where('from_expert', $byExpert)->exists()) {
                throw new ApiException('dispute_closed', 409);
            }

            return $booking->disputes()->create(['from_expert' => $byExpert, 'reason' => $reason, 'detail' => $detail]);
        });
    }

    /** @param int|null $refundMinor Null when nothing goes back. */
    public function decide(ConsultDispute $dispute, ?int $refundMinor, bool $warn, string $answer, Refunds $refunds): void
    {
        DB::transaction(function () use ($dispute, $refundMinor, $warn, $answer, $refunds): void {
            $dispute = ConsultDispute::lockForUpdate()->findOrFail($dispute->id);
            $booking = ConsultBooking::with(['user', 'consultant.user'])->lockForUpdate()->findOrFail($dispute->consult_booking_id);

            if ($dispute->status !== 'open') {
                throw new ApiException('dispute_closed', 409);
            }

            $order = $this->order($booking);

            if ($refundMinor !== null && $refundMinor > $order->total_minor - $order->refunded_minor) {
                throw new ApiException('refund_too_much', 409);
            }

            $dispute->update([
                'status' => $refundMinor === null ? 'declined' : 'refunded', 'warned' => $warn, 'answer' => $answer, 'decided_by' => auth()->id(), 'decided_at' => now(),
            ]);
            AuditLog::record('consult.decided', $dispute, ['refund' => $refundMinor, 'warned' => $warn]);

            if ($refundMinor !== null) {
                $refunds->returnAll($order, 'dispute', $refundMinor);
            }

            $this->notifier->send($dispute->from_expert ? $booking->consultant->user : $booking->user, NoticeEvent::ConsultDecided, $this->facts($booking));

            if ($warn) {
                $this->notifier->send($booking->consultant->user, NoticeEvent::ConsultWarned, $this->facts($booking));
            }
        });
    }

    public function order(ConsultBooking $booking): Order
    {
        return Order::where('kind', OrderKind::Consultation)->where('item_id', $booking->id)->firstOrFail();
    }

    private function release(ConsultBooking $booking): void
    {
        $order = $this->order($booking);
        $amount = $order->total_minor - $order->refunded_minor;
        $this->ledger->post('consult_released', "consult:{$booking->id}", 'BDT', [
            [Account::ConsultHeld, $amount, null],
            ...array_map(fn (Share $share): array => [$share->account, -$share->amountMinor, $share->userId], $this->parts($booking, $amount)),
        ], $order);
        $booking->update(['released_at' => now()]);
    }

    /** @return list<Share> */
    private function parts(ConsultBooking $booking, int $amount): array
    {
        $ours = intdiv($amount * $booking->commission_percent, 100);

        return [new Share(Account::ConsultIncome, $ours), new Share(Account::TeacherShare, $amount - $ours, $booking->consultant->user_id)];
    }

    private function lock(int $consultant, bool $public = true): Consultant
    {
        return Consultant::with(['times', 'daysOff', 'category'])->when($public, fn ($query) => $query->public())->lockForUpdate()->find($consultant)
            ?? throw new ApiException('slot_taken', 409);
    }

    private function needsFree(Consultant $consultant, string $starts, int $minutes, ?ConsultBooking $except = null): CarbonImmutable
    {
        $wanted = CarbonImmutable::parse($starts)->utc();

        foreach ($this->slots->free($consultant, $minutes, null, $except) as $free) {
            if ($free->equalTo($wanted)) {
                return $wanted;
            }
        }

        throw new ApiException('slot_taken', 409);
    }

    private function mustBeAhead(ConsultBooking $booking): void
    {
        if ($booking->status !== 'confirmed' || $booking->starts_at->isPast()) {
            throw new ApiException('booking_changed', 409);
        }
    }

    private function dropHeld(ConsultBooking $booking): void
    {
        $booking->update(['status' => 'cancelled', 'cancelled_by' => 'client', 'finished_at' => now()]);
        Order::where('kind', OrderKind::Consultation)->where('item_id', $booking->id)->where('status', OrderStatus::Pending)->update(['status' => OrderStatus::Expired]);
    }

    private function tellBoth(ConsultBooking $booking, NoticeEvent $event): void
    {
        $this->notifier->send($booking->user, $event, $this->facts($booking));
        $this->notifier->send($booking->consultant->user, $event, $this->facts($booking));
    }

    /** No names and no subject: messages are stored and may be read by others. @return array<string, int|string> */
    private function facts(ConsultBooking $booking): array
    {
        return ['reference' => $booking->reference(), 'starts_at' => $booking->starts_at->toIso8601String()];
    }
}
