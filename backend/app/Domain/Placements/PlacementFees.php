<?php

namespace App\Domain\Placements;

use App\Domain\Growth\Referrals;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Payments\Orders\Share;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Placements\Enums\ReviewReason;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\FeeReviewRequest;
use App\Models\Order;
use App\Models\Placement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The tutor's one-time fee: due after the first salary, never before. */
final readonly class PlacementFees implements Sale
{
    /** When nobody told us about a salary, we expect it on this day. */
    private const int EXPECTED_SALARY_DAY = 30;

    private const int PRIORITY_DAYS = 60;

    public function __construct(private Orders $orders, private Standing $standing, private Notifier $notifier, private Referrals $referrals) {}

    /** The tutor or the guardian says when the first salary was paid. */
    public function salaryPaid(Placement $placement, CarbonImmutable $day): void
    {
        DB::transaction(function () use ($placement, $day): void {
            $placement = $this->lockUnsettled($placement);

            if ($placement->first_salary_on !== null) {
                throw new ApiException('placement_changed', 409);
            }

            $placement->update([
                'first_salary_on' => $day,
                'fee_status' => FeeStatus::Due,
                'due_on' => $day->addDays($placement->rules['due_days']),
            ]);
            AuditLog::record('placement.salary_confirmed', $placement, ['day' => $day->toDateString()]);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::FeeDue, $this->facts($placement));
        });
    }

    /** Opens the order for the fee, or finds the one that is already open. */
    public function pay(Placement $placement): Order
    {
        return DB::transaction(function () use ($placement): Order {
            $placement = $this->lockUnsettled($placement);
            $open = $this->openOrder($placement);

            if ($open !== null && $open->price_minor === $placement->fee_minor && $open->expires_at->isFuture()) {
                return $open;
            }

            $this->closeOrder($open);
            $requirement = $placement->requirement;

            return $this->orders->open(
                $placement->tutorProfile->user, OrderKind::PlacementFee, $placement->id,
                ['en' => 'Tuition fee', 'bn' => 'টিউশন ফি'],
                ['en' => "{$placement->reference()} · {$requirement->title('en')}", 'bn' => "{$placement->reference()} · {$requirement->title('bn')}"],
                $placement->fee_minor,
            );
        });
    }

    public function askReview(Placement $placement, ReviewReason $reason, ?string $note): void
    {
        DB::transaction(function () use ($placement, $reason, $note): void {
            $placement = $this->lockUnsettled($placement);

            if ($placement->feeReviews()->where('status', FeeReviewRequest::OPEN)->exists()) {
                throw new ApiException('review_open', 409);
            }

            $placement->feeReviews()->create(['reason' => $reason, 'note' => $note, 'status' => FeeReviewRequest::OPEN]);
        });
    }

    /** @param int|null $newFee What the tutor pays instead; null leaves the fee as it is. */
    public function decideReview(FeeReviewRequest $request, ?int $newFee, string $answer): void
    {
        DB::transaction(function () use ($request, $newFee, $answer): void {
            $placement = $this->lockUnsettled($request->placement);
            $request = FeeReviewRequest::lockForUpdate()->findOrFail($request->id);

            if ($request->status !== FeeReviewRequest::OPEN) {
                throw new ApiException('payment_decided', 409);
            }

            if ($newFee !== null && $newFee >= $placement->fee_minor) {
                throw new ApiException('fee_not_lower', 409);
            }

            $request->update([
                'status' => $newFee === null ? FeeReviewRequest::DECLINED : FeeReviewRequest::ACCEPTED,
                'new_fee_minor' => $newFee, 'answer' => $answer, 'decided_by' => auth()->id(), 'decided_at' => now(),
            ]);
            AuditLog::record('placement.fee_reviewed', $placement, ['from' => $placement->fee_minor, 'to' => $newFee]);

            if ($newFee !== null) {
                $this->closeOrder($this->openOrder($placement));
            }

            // The days of waiting for our answer do not count against the tutor.
            $inAWeek = Placement::today()->addDays($placement->rules['due_days']);
            $placement->update(match (true) {
                $newFee === 0 => ['fee_minor' => 0, 'fee_status' => FeeStatus::Waived, 'settled_on' => Placement::today(), 'paused_at' => null],
                default => [
                    'fee_minor' => $newFee ?? $placement->fee_minor,
                    'due_on' => $placement->due_on === null || $placement->due_on->gt($inAWeek) ? $placement->due_on : $inAWeek,
                    'paused_at' => null,
                ],
            });

            if ($newFee === 0 && $request->reason === ReviewReason::NotPaid) {
                $placement->tutorProfile->update(['priority_until' => now()->addDays(self::PRIORITY_DAYS)]);
            }

            $this->standing->refresh($placement->tutorProfile);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::FeeReviewed, $this->facts($placement));
        });
    }

    /** Runs every morning: fees become due, reminders go out, and late accounts are paused. */
    public function runDay(): void
    {
        $today = Placement::today();
        $open = Placement::whereIn('fee_status', FeeStatus::unsettled())
            ->whereIn('status', [PlacementStatus::Active, PlacementStatus::Ended])
            ->whereNull('paused_at')->whereDoesntHave('openReview')
            ->where('starts_on', '<=', $today->subDays(1));

        foreach ($open->lazyById() as $placement) {
            // One broken row must not stop everyone else's reminders.
            rescue(fn () => DB::transaction(fn () => $this->runOne($placement, $today)));
        }
    }

    public function remind(Placement $placement): void
    {
        DB::transaction(function () use ($placement): void {
            $placement = $this->lockUnsettled($placement);

            if ($placement->reminders()->where('created_at', '>', now()->subDay())->exists()) {
                throw new ApiException('reminded_already', 409);
            }

            $placement->reminders()->create(['day' => null]);
            AuditLog::record('placement.reminded', $placement);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::FeeReminder, $this->facts($placement));
        });
    }

    public function canDeliver(Order $order): bool
    {
        $placement = Placement::findOrFail($order->item_id);

        return in_array($placement->fee_status, FeeStatus::unsettled(), true) && $placement->fee_minor === $order->price_minor;
    }

    public function paid(Order $order): void
    {
        $placement = Placement::with('tutorProfile')->lockForUpdate()->findOrFail($order->item_id);
        // A bank transfer counts from the day the tutor sent it, not from the day we confirmed it.
        $sent = $order->payments()->where('status', PaymentStatus::Paid)->min('created_at');
        $day = $sent === null ? Placement::today() : CarbonImmutable::parse($sent, 'UTC')->setTimezone('Asia/Dhaka')->startOfDay()->shiftTimezone('UTC');
        $placement->feeReviews()->where('status', FeeReviewRequest::OPEN)->update(['status' => FeeReviewRequest::DECLINED, 'decided_at' => now()]);
        $placement->update([
            'fee_status' => FeeStatus::Paid,
            'settled_on' => $day,
            'paid_on_time' => $placement->due_on === null || $day->lte($placement->due_on),
            'paused_at' => null,
        ]);
        $this->standing->refresh($placement->tutorProfile);
        $this->referrals->confirmed($placement);
    }

    public function refunded(Order $order, bool $full): void
    {
        $placement = Placement::with('tutorProfile')->lockForUpdate()->findOrFail($order->item_id);
        $placement->update([
            'fee_minor' => $order->price_minor - $order->refunded_minor,
            ...($full ? ['fee_status' => FeeStatus::Waived, 'fee_minor' => 0, 'paid_on_time' => null] : []),
        ]);
        $this->standing->refresh($placement->tutorProfile);
    }

    public function split(Order $order, int $amountMinor): array
    {
        return [new Share(Account::PlacementIncome, $amountMinor)];
    }

    public function path(Order $order): string
    {
        return '/teacher/dues';
    }

    private function runOne(Placement $placement, CarbonImmutable $today): void
    {
        $placement = Placement::with(['tutorProfile.user', 'requirement'])->lockForUpdate()->findOrFail($placement->id);

        if (! in_array($placement->fee_status, FeeStatus::unsettled(), true) || $placement->paused_at !== null
            || $placement->openReview()->exists() || $this->openOrder($placement)?->payments()->where('status', PaymentStatus::Checking)->exists()) {
            return;
        }

        $age = $placement->age();
        $rules = $placement->rules;

        if ($placement->fee_status === FeeStatus::Waiting && $age >= self::EXPECTED_SALARY_DAY) {
            $placement->update([
                'fee_status' => FeeStatus::Due,
                'due_on' => $placement->starts_on->addDays(self::EXPECTED_SALARY_DAY + $rules['due_days']),
            ]);
        }

        if ($age >= $rules['pause_days'] && $placement->due_on?->lt($today)) {
            $placement->update(['paused_at' => now()]);
            $this->standing->refresh($placement->tutorProfile);
            AuditLog::record('placement.paused', $placement);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::FeePaused, $this->facts($placement));

            return;
        }

        // After a day without the scheduler, only the newest reminder is sent.
        $day = max([0, ...array_filter($rules['reminder_days'], fn (int $day): bool => $day <= $age)]);

        if ($day > 0 && ! $placement->reminders()->where('day', '>=', $day)->exists()) {
            $placement->reminders()->create(['day' => $day]);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::FeeReminder, $this->facts($placement));
        }
    }

    private function openOrder(Placement $placement): ?Order
    {
        return Order::where('kind', OrderKind::PlacementFee)->where('item_id', $placement->id)
            ->where('status', OrderStatus::Pending)->latest('id')->first();
    }

    private function closeOrder(?Order $order): void
    {
        if ($order?->payments()->where('status', PaymentStatus::Checking)->exists()) {
            throw new ApiException('already_checking', 409);
        }

        $order?->update(['status' => OrderStatus::Expired]);
    }

    private function lockUnsettled(Placement $placement): Placement
    {
        $locked = Placement::with(['tutorProfile.user', 'requirement.subjects', 'requirement.classLevel'])->lockForUpdate()->findOrFail($placement->id);

        if (! in_array($locked->fee_status, FeeStatus::unsettled(), true)
            || ! in_array($locked->status, [PlacementStatus::Active, PlacementStatus::Ended], true)) {
            throw new ApiException('placement_changed', 409);
        }

        return $locked;
    }

    /** @return array{placement: string, fee: int} */
    private function facts(Placement $placement): array
    {
        return ['placement' => $placement->reference(), 'fee' => intdiv($placement->fee_minor, 100)];
    }
}
