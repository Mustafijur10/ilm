<?php

namespace App\Domain\Classes;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Classes\Enums\PeriodStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Payments\Orders\Share;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\Classroom;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\EnrolmentPeriod;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Students join, pay month by month, and leave. A month runs from the day of
 * joining. Whoever counts or takes seats locks the classroom first.
 */
final readonly class Enrolments implements Sale
{
    public function __construct(
        private Orders $orders,
        private Settings $settings,
        private Notifier $notifier,
        private FirstLogin $firstLogin,
    ) {}

    /**
     * Active students, and people who are paying right now.
     *
     * @param  Builder<Enrolment>  $query
     * @return Builder<Enrolment>
     */
    public static function holdingSeat(Builder $query): Builder
    {
        return $query->where(fn (Builder $either) => $either
            ->where('enrolments.status', EnrolmentStatus::Active)
            ->orWhereExists(fn ($order) => $order->selectRaw('1')->from('orders')
                ->join('enrolment_periods', 'enrolment_periods.id', '=', 'orders.item_id')
                ->whereColumn('enrolment_periods.enrolment_id', 'enrolments.id')
                ->where('orders.kind', OrderKind::ClassMonth)
                ->where('orders.status', OrderStatus::Pending)
                ->where('orders.expires_at', '>', now())));
    }

    /**
     * @param  array{student_name: string, class_level_id?: int|null, gender?: string|null}  $student
     * @return array{Enrolment, Order|null} The order is what has to be paid now.
     */
    public function join(User $user, Classroom $classroom, array $student, bool $trial): array
    {
        if (! in_array($user->role(), Role::LEARNERS, true)) {
            throw new ApiException('other_account', 409);
        }

        if (! in_array($user->status, [AccountStatus::Active, ...AccountStatus::waiting()], true)) {
            throw new ApiException('account_not_active', 403);
        }

        return DB::transaction(function () use ($user, $classroom, $student, $trial): array {
            $classroom = Classroom::public()->lockForUpdate()->find($classroom->id) ?? throw new ApiException('class_closed', 409);
            $wanted = ['girls' => 'female', 'boys' => 'male'][$classroom->audience->value] ?? null;

            if ($wanted !== null && ($student['gender'] ?? null) !== $wanted) {
                throw new ApiException("class_for_{$classroom->audience->value}", 409);
            }

            $enrolment = $classroom->enrolments()->where('user_id', $user->id)->where('student_name', $student['student_name'])->first();

            if ($enrolment?->status === EnrolmentStatus::Active) {
                throw new ApiException('already_joined', 409);
            }

            if ($trial && $enrolment !== null && $enrolment->trial_ends_at !== null) {
                throw new ApiException('trial_used', 409);
            }

            $open = $enrolment === null ? null : $this->openOrder($enrolment);

            if ($open === null) {
                $this->needsSeat($classroom, $enrolment);
            }

            $enrolment ??= new Enrolment(['classroom_id' => $classroom->id, 'user_id' => $user->id, 'student_name' => $student['student_name']]);
            $enrolment->class_level_id = $student['class_level_id'] ?? $enrolment->class_level_id;

            if ($trial) {
                $enrolment->fill(['status' => EnrolmentStatus::Trial, 'trial_ends_at' => $this->trialEnd($classroom), 'ended_at' => null, 'end_reason' => null])->save();

                return [$enrolment->setRelation('classroom', $classroom), null];
            }

            if (! $enrolment->exists || $enrolment->status === EnrolmentStatus::Ended) {
                $enrolment->fill(['status' => EnrolmentStatus::Pending, 'paid_until' => null, 'ended_at' => null, 'end_reason' => null]);
            }

            $enrolment->save();
            $hold = now()->addMinutes($this->settings->get('classes.hold_minutes'));

            return [$enrolment, $open ?? $this->order($enrolment->setRelation('classroom', $classroom), $user, $hold)];
        });
    }

    /** The order for the next month. */
    public function renew(Enrolment $enrolment): Order
    {
        return DB::transaction(function () use ($enrolment): Order {
            $classroom = Classroom::lockForUpdate()->findOrFail($enrolment->classroom_id);
            $enrolment = Enrolment::with('user')->lockForUpdate()->findOrFail($enrolment->id)->setRelation('classroom', $classroom);

            if ($enrolment->status !== EnrolmentStatus::Active || $classroom->status !== ClassroomStatus::Live) {
                throw new ApiException('class_closed', 409);
            }

            if (! $this->mayRenew($enrolment)) {
                throw new ApiException('paid_already', 409);
            }

            $enrolment->update(['end_reason' => null]);

            return $this->openOrder($enrolment) ?? $this->order($enrolment, $enrolment->user, $this->lastMoment($enrolment));
        });
    }

    /** The next month can be paid a few days before the paid days end. */
    public function mayRenew(Enrolment $enrolment): bool
    {
        return $enrolment->status === EnrolmentStatus::Active && $enrolment->classroom->status === ClassroomStatus::Live
            && $enrolment->paid_until->subDays($this->settings->get('classes.notice_days'))->lte(Enrolment::today());
    }

    /** Paid days stay usable; there is just no next month. */
    public function leave(Enrolment $enrolment): void
    {
        DB::transaction(function () use ($enrolment): void {
            $enrolment = Enrolment::lockForUpdate()->findOrFail($enrolment->id);

            if ($enrolment->status === EnrolmentStatus::Ended) {
                throw new ApiException('class_closed', 409);
            }

            $this->dropOrder($enrolment);
            $enrolment->status === EnrolmentStatus::Active
                ? $enrolment->update(['end_reason' => 'left'])
                : $this->end($enrolment, 'left');
        });
    }

    /** Runs every morning: asks for the next month and frees the seats of those who did not pay. */
    public function runDay(): void
    {
        $today = Enrolment::today();
        $notice = $today->addDays($this->settings->get('classes.notice_days'));

        Enrolment::where('status', EnrolmentStatus::Active)->where('paid_until', '<=', $notice)
            ->whereHas('classroom', fn (Builder $classroom) => $classroom->where('status', ClassroomStatus::Live))
            ->eachById(fn (Enrolment $enrolment) => rescue(fn () => DB::transaction(fn () => $this->runOne($enrolment, $today))));

        // A trial that nobody continued, and seats that were never paid.
        Enrolment::where('status', EnrolmentStatus::Trial)->where('trial_ends_at', '<', now()->subWeek())
            ->eachById(fn (Enrolment $enrolment) => $this->openOrder($enrolment) === null ? $this->end($enrolment, 'trial_over') : null);
        Enrolment::where('status', EnrolmentStatus::Pending)->where('updated_at', '<', now()->subDay())
            ->eachById(fn (Enrolment $enrolment) => $this->openOrder($enrolment) === null ? $this->end($enrolment, 'not_paid') : null);
    }

    /** The classroom was paused for some days. */
    public function addDays(Classroom $classroom, int $days): void
    {
        if ($days < 1) {
            return;
        }

        foreach ($classroom->enrolments()->where('status', EnrolmentStatus::Active)->get() as $enrolment) {
            $enrolment->periods()->where('status', PeriodStatus::Paid)->where('ends_on', $enrolment->paid_until->toDateString())
                ->update(['ends_on' => $enrolment->paid_until->addDays($days)->toDateString()]);
            $enrolment->update(['paid_until' => $enrolment->paid_until->addDays($days)]);
        }
    }

    public function closeOne(Enrolment $enrolment, CarbonImmutable $lastDay, Refunds $refunds): void
    {
        $this->dropOrder($enrolment);

        foreach ($enrolment->periods()->where('status', PeriodStatus::Paid)->where('ends_on', '>', $lastDay->toDateString())->get() as $period) {
            $order = Order::where('kind', OrderKind::ClassMonth)->where('item_id', $period->id)->where('status', OrderStatus::Paid)->first();

            if ($order !== null) {
                $refunds->returnAll($order, 'class_closed', $this->unused($period, $enrolment, $order, $lastDay));
            }
        }

        $this->end($enrolment->refresh(), 'class_closed');
    }

    public function canDeliver(Order $order): bool
    {
        $period = EnrolmentPeriod::with('enrolment')->findOrFail($order->item_id);
        $enrolment = $period->enrolment;
        $classroom = Classroom::public()->lockForUpdate()->find($enrolment->classroom_id);

        if ($classroom === null || $period->status !== PeriodStatus::Unpaid) {
            return false;
        }

        // The own seat counts as taken while the order is open.
        return $enrolment->status === EnrolmentStatus::Active
            || ($order->status === OrderStatus::Pending && $order->expires_at?->isFuture())
            || $this->taken($classroom, $enrolment) < $classroom->seats;
    }

    public function paid(Order $order): void
    {
        $period = EnrolmentPeriod::lockForUpdate()->findOrFail($order->item_id);
        $enrolment = Enrolment::with(['classroom.tutorProfile.user', 'user'])->lockForUpdate()->findOrFail($period->enrolment_id);
        $new = $enrolment->status !== EnrolmentStatus::Active;
        // A class that has not begun yet is paid from its first day.
        $starts = $new ? Enrolment::today()->max($enrolment->classroom->starts_on) : $enrolment->paid_until->addDay();
        $ends = $starts->addMonthNoOverflow()->subDay();
        $period->update(['status' => PeriodStatus::Paid, 'starts_on' => $starts, 'ends_on' => $ends]);
        $enrolment->update([
            'status' => EnrolmentStatus::Active, 'paid_until' => $ends, 'joined_at' => $enrolment->joined_at ?? now(),
            'ended_at' => null, 'end_reason' => null,
        ]);

        if ($new) {
            $facts = ['class' => $enrolment->classroom->title, 'enrolment' => $enrolment->id, 'classroom' => $enrolment->classroom_id, 'student' => $enrolment->student_name];
            // A new student gets the login instead of the welcome message.
            $this->notifier->send($enrolment->user, NoticeEvent::ClassJoined, $facts, sms: ! $this->firstLogin->send($enrolment->user, $enrolment->classroom->title));
            $this->notifier->send($enrolment->classroom->tutorProfile->user, NoticeEvent::StudentJoined, $facts, sms: false);
        }
    }

    public function refunded(Order $order, bool $full): void
    {
        if (! $full) {
            return;
        }

        $period = EnrolmentPeriod::lockForUpdate()->findOrFail($order->item_id);
        $period->update(['status' => PeriodStatus::Refunded]);
        $enrolment = Enrolment::lockForUpdate()->findOrFail($period->enrolment_id);

        if ($enrolment->status !== EnrolmentStatus::Active) {
            return;
        }

        $left = $enrolment->periods()->where('status', PeriodStatus::Paid)->max('ends_on');
        $left === null || CarbonImmutable::parse($left)->lt(Enrolment::today())
            ? $this->end($enrolment, 'refunded')
            : $enrolment->update(['paid_until' => $left]);
    }

    public function split(Order $order, int $amountMinor): array
    {
        $period = EnrolmentPeriod::with('enrolment.classroom.tutorProfile')->findOrFail($order->item_id);
        $teacher = intdiv($amountMinor * $period->teacher_percent, 100);

        return [
            new Share(Account::TeacherShare, $teacher, $period->enrolment->classroom->tutorProfile->user_id),
            new Share(Account::ClassIncome, $amountMinor - $teacher),
        ];
    }

    public function path(Order $order): string
    {
        return '/student/classes/'.EnrolmentPeriod::findOrFail($order->item_id)->enrolment_id;
    }

    /**
     * What the refund policy says about this order: its age, and how many lessons were attended.
     *
     * @return array{days: int, attended: int, in_policy: bool}
     */
    public function refundFacts(Order $order): array
    {
        $period = EnrolmentPeriod::findOrFail($order->item_id);
        $attended = $period->starts_on === null ? 0 : ClassSession::done()
            ->where('starts_at', '>=', $period->starts_on)->where('starts_at', '<', $period->ends_on->addDay())
            ->whereHas('attendance', fn (Builder $row) => $row->where('enrolment_id', $period->enrolment_id)->where('is_present', true))->count();
        $days = (int) $order->paid_at?->diffInDays(now());

        return [
            'days' => $days,
            'attended' => $attended,
            'in_policy' => $days < $this->settings->get('classes.refund_days') && $attended < $this->settings->get('classes.refund_lessons'),
        ];
    }

    private function runOne(Enrolment $enrolment, CarbonImmutable $today): void
    {
        $enrolment = Enrolment::with(['user', 'classroom'])->lockForUpdate()->findOrFail($enrolment->id);
        $left = $enrolment->end_reason === 'left';
        $last = $left ? $enrolment->paid_until : $enrolment->paid_until->addDays($this->settings->get('classes.grace_days'));
        $facts = ['class' => $enrolment->classroom->title, 'enrolment' => $enrolment->id, 'fee' => intdiv($enrolment->classroom->fee_minor, 100), 'day' => $enrolment->paid_until->toDateString()];
        $order = $this->openOrder($enrolment);

        if ($last->lt($today)) {
            // Staff still look for this bank transfer.
            if ($order?->payments()->where('status', PaymentStatus::Checking)->exists()) {
                return;
            }

            $this->dropOrder($enrolment);
            $this->end($enrolment, $left ? 'left' : 'not_paid');
            $this->notifier->send($enrolment->user, NoticeEvent::ClassEnded, $facts, sms: ! $left);

            return;
        }

        if ($left) {
            return;
        }

        if ($order === null) {
            $this->order($enrolment, $enrolment->user, $this->lastMoment($enrolment));
            $this->notifier->send($enrolment->user, NoticeEvent::ClassFeeDue, $facts);
        } elseif ($enrolment->paid_until->addDay()->eq($today)) {
            $this->notifier->send($enrolment->user, NoticeEvent::ClassFeeDue, $facts);
        }
    }

    private function order(Enrolment $enrolment, User $payer, CarbonInterface $until): Order
    {
        $classroom = $enrolment->classroom;
        $period = $enrolment->periods()->create([
            'fee_minor' => $classroom->fee_minor, 'teacher_percent' => $classroom->teacher_percent, 'status' => PeriodStatus::Unpaid,
        ]);

        return $this->orders->open(
            $payer, OrderKind::ClassMonth, $period->id,
            ['en' => $classroom->title, 'bn' => $classroom->title],
            ['en' => "One month · {$enrolment->student_name}", 'bn' => "এক মাস · {$enrolment->student_name}"],
            $classroom->fee_minor, until: $until,
        );
    }

    /** The order people can still pay, if any. */
    public function openOrder(Enrolment $enrolment): ?Order
    {
        return Order::where('kind', OrderKind::ClassMonth)
            ->whereIn('item_id', $enrolment->periods()->where('status', PeriodStatus::Unpaid)->select('id'))
            ->where('status', OrderStatus::Pending)->where('expires_at', '>', now())->latest('id')->first();
    }

    private function dropOrder(Enrolment $enrolment): void
    {
        Order::where('kind', OrderKind::ClassMonth)->whereIn('item_id', $enrolment->periods()->where('status', PeriodStatus::Unpaid)->select('id'))
            ->where('status', OrderStatus::Pending)->update(['status' => OrderStatus::Expired]);
    }

    private function end(Enrolment $enrolment, string $reason): void
    {
        $enrolment->update(['status' => EnrolmentStatus::Ended, 'ended_at' => now(), 'end_reason' => $reason]);
    }

    private function needsSeat(Classroom $classroom, ?Enrolment $own): void
    {
        if ($this->taken($classroom, $own) >= $classroom->seats) {
            throw new ApiException('class_full', 409);
        }
    }

    private function taken(Classroom $classroom, ?Enrolment $except): int
    {
        return self::holdingSeat($classroom->enrolments()->getQuery())
            ->when($except?->exists, fn (Builder $query) => $query->whereKeyNot($except->id))->count();
    }

    private function trialEnd(Classroom $classroom): CarbonImmutable
    {
        $lessons = $this->settings->get('classes.trial_lessons');
        $last = $lessons === 0 ? null : $classroom->sessions()->ahead()->limit($lessons)->get()->last();

        return $last?->endsAt() ?? throw new ApiException('no_trial', 409);
    }

    private function lastMoment(Enrolment $enrolment): CarbonImmutable
    {
        $day = $enrolment->paid_until->max(Enrolment::today())->addDays($this->settings->get('classes.grace_days') + 1);

        return CarbonImmutable::parse($day->toDateString(), 'Asia/Dhaka')->utc();
    }

    /** The share of the month after the last day; everything when no lesson took place. */
    private function unused(EnrolmentPeriod $period, Enrolment $enrolment, Order $order, CarbonImmutable $lastDay): int
    {
        $total = (int) $period->starts_on->diffInDays($period->ends_on) + 1;
        $left = min($total, (int) $lastDay->diffInDays($period->ends_on));
        $had = $left < $total && ClassSession::done()->where('classroom_id', $enrolment->classroom_id)
            ->where('starts_at', '>=', $period->starts_on)->exists();

        return $had ? intdiv($order->total_minor * $left, $total) : $order->total_minor;
    }
}
