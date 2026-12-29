<?php

namespace App\Domain\Academy;

use App\Domain\Accounts\Enums\Role;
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
use App\Models\AcademyPeriod;
use App\Models\AcademyPlan;
use App\Models\AcademySession;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\TutorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Families pay for a month of classes in their own currency. ILM holds that money and
 * earns it class by class: then the teacher's part is booked in taka. So classes that
 * did not happen can be carried over or refunded, and a new teacher gets the right part.
 */
final readonly class Subscriptions implements Sale
{
    /** After this many days without a payment and without classes a subscription ends. */
    private const int END_DAYS = 14;

    public function __construct(
        private Orders $orders,
        private Ledger $ledger,
        private Settings $settings,
        private Notifier $notifier,
        private FirstLogin $firstLogin,
    ) {}

    /**
     * Staff enrol a student after the trial. The family gets a login when it has none.
     *
     * @param  array{name: string, phone: string, email?: string|null, student_name: string, student_age: int, academy_course_id: int, country: string, timezone: string, currency: string, meeting_link: string, times: list<array{weekday: int, starts_at: string}>, locale: string}  $data
     */
    public function enrol(array $data, AcademyPlan $plan, TutorProfile $tutor, ?AcademyTrial $trial): AcademySubscription
    {
        return DB::transaction(function () use ($data, $plan, $tutor, $trial): AcademySubscription {
            $known = User::firstWhere('phone', $data['phone']);

            if ($known !== null && $known->role() !== Role::Family) {
                throw new ApiException('phone_other_account', 409);
            }

            $user = $known ?? $this->firstLogin->createFamily($data['phone'], [
                'name' => $data['name'], 'email' => $data['email'] ?? null, 'locale' => $data['locale'],
            ]);
            $subscription = AcademySubscription::create([
                'user_id' => $user->id, 'academy_trial_id' => $trial?->id, 'academy_course_id' => $data['academy_course_id'],
                'academy_plan_id' => $plan->id, 'tutor_profile_id' => $tutor->id, 'student_name' => $data['student_name'],
                'student_age' => $data['student_age'], 'country' => $data['country'], 'timezone' => $data['timezone'],
                'meeting_link' => $data['meeting_link'], 'currency' => $data['currency'], 'price_minor' => $plan->prices[$data['currency']],
                'classes' => $plan->classes, 'minutes' => $plan->minutes,
                'teacher_percent' => 100 - $this->settings->get('fees.academy_share_percent'), 'status' => 'waiting',
            ]);
            $subscription->times()->createMany($data['times']);
            $trial?->update(['status' => 'enrolled', 'user_id' => $user->id]);
            AuditLog::record('academy.enrolled', $subscription);
            $this->order($subscription->load(['course', 'user']));
            $this->firstLogin->send($user, 'ILM Academy');
            $this->notifier->send($user, NoticeEvent::AcademyReady, $this->facts($subscription));

            return $subscription;
        });
    }

    /** The order that is open, or a new one for the next month. */
    public function renew(AcademySubscription $subscription): Order
    {
        return DB::transaction(function () use ($subscription): Order {
            $subscription = AcademySubscription::with(['user', 'course'])->lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->status === 'ended') {
                throw new ApiException('subscription_ended', 409);
            }

            $open = $this->openOrder($subscription);

            if ($open === null && ! $this->mayRenew($subscription)) {
                throw new ApiException('paid_already', 409);
            }

            return $open ?? $this->order($subscription);
        });
    }

    public function mayRenew(AcademySubscription $subscription): bool
    {
        $until = $this->paidUntil($subscription);

        return $subscription->status === 'waiting' || ($subscription->status === 'active' && ($until === null
            || $until->subDays($this->settings->get('academy.renew_days'))->lte(CarbonImmutable::today())));
    }

    public function openOrder(AcademySubscription $subscription): ?Order
    {
        return Order::where('kind', OrderKind::AcademyMonth)->whereIn('item_id', $subscription->periods()->where('status', 'unpaid')->select('id'))
            ->where('status', OrderStatus::Pending)->where('expires_at', '>', now())->latest('id')->first();
    }

    public function paidUntil(AcademySubscription $subscription): ?CarbonImmutable
    {
        $day = $subscription->periods()->where('status', 'paid')->max('ends_on');

        return $day === null ? null : CarbonImmutable::parse($day);
    }

    public function canDeliver(Order $order): bool
    {
        $period = AcademyPeriod::with('subscription')->lockForUpdate()->findOrFail($order->item_id);

        return $period->status === 'unpaid' && $period->subscription->status !== 'ended';
    }

    public function paid(Order $order): void
    {
        $period = AcademyPeriod::lockForUpdate()->findOrFail($order->item_id);
        $subscription = AcademySubscription::with(['user', 'course', 'tutorProfile.user'])->lockForUpdate()->findOrFail($period->academy_subscription_id);
        $new = $subscription->status === 'waiting';
        $starts = CarbonImmutable::today()->max($this->paidUntil($subscription)?->addDay() ?? CarbonImmutable::today());
        $period->update(['status' => 'paid', 'starts_on' => $starts, 'ends_on' => $starts->addMonthNoOverflow()->subDay()]);
        $subscription->update(['status' => 'active', 'end_reason' => null]);
        $this->plan($subscription);

        if ($new) {
            $this->notifier->send($subscription->tutorProfile->user, NoticeEvent::AcademyAssigned, $this->facts($subscription));
        }
    }

    public function refunded(Order $order, bool $full): void
    {
        $period = AcademyPeriod::lockForUpdate()->findOrFail($order->item_id);
        $subscription = AcademySubscription::lockForUpdate()->findOrFail($period->academy_subscription_id);
        // As many classes stay as the money that is left can pay.
        $left = $period->price_minor - $order->refunded_minor - $period->worth($period->used);
        $classes = $full ? 0 : max(0, intdiv($left * $period->classes, $period->price_minor));
        $period->update([
            'returned' => $period->classes - $period->used - min($classes, $period->classes - $period->used),
            'status' => $full && $period->used === 0 ? 'refunded' : $period->status,
        ]);
        $this->plan($subscription);
    }

    /** Held in the family's currency until the classes take place. */
    public function split(Order $order, int $amountMinor): array
    {
        return [new Share(Account::AcademyHeld, $amountMinor)];
    }

    public function path(Order $order): string
    {
        return '/family';
    }

    /** As many planned classes as were paid for: missing ones are added at the end, others are taken away. */
    public function plan(AcademySubscription $subscription): void
    {
        $times = $subscription->times()->get();
        $planned = $subscription->sessions()->where('status', 'planned')->orderBy('starts_at')->get();
        $missing = ($subscription->status === 'active' ? $subscription->classesLeft() : 0) - $planned->count();

        if ($missing < 0) {
            $extra = $planned->filter(fn (AcademySession $session): bool => $session->starts_at->isFuture())->reverse()->take(-$missing);
            AcademySession::whereKey($extra->modelKeys())->delete();

            return;
        }

        if ($missing === 0 || $times->isEmpty()) {
            return;
        }

        $taken = $planned->map(fn (AcademySession $session): int => $session->starts_at->timestamp)->all();
        $last = $planned->last()?->starts_at;
        // The first class is not within the next hours, so everybody can prepare.
        $from = $last !== null && $last->isFuture() ? $last : CarbonImmutable::now()->addHours($this->settings->get('academy.notice_hours'));
        $day = $from->setTimezone($subscription->timezone)->startOfDay();

        for ($days = 0; $missing > 0 && $days < 400; $days++, $day = $day->addDay()) {
            foreach ($times->where('weekday', $day->dayOfWeek)->sortBy('starts_at') as $time) {
                $starts = CarbonImmutable::parse("{$day->toDateString()} {$time->starts_at}", $subscription->timezone)->utc();

                if ($missing > 0 && $starts->gt($from) && ! in_array($starts->timestamp, $taken, true)) {
                    $subscription->sessions()->create([
                        'tutor_profile_id' => $subscription->tutor_profile_id, 'starts_at' => $starts, 'minutes' => $subscription->minutes, 'status' => 'planned',
                    ]);
                    $missing--;
                }
            }
        }
    }

    /**
     * After the class: "done", "missed" by the student, or "teacher_missed". Only the last one gives the class back.
     */
    public function mark(AcademySession $session, string $status, ?string $note): void
    {
        DB::transaction(function () use ($session, $status, $note): void {
            $subscription = AcademySubscription::with(['tutorProfile', 'user', 'course'])->lockForUpdate()->findOrFail($session->academy_subscription_id);
            $session = AcademySession::with('tutorProfile')->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'planned' || $session->starts_at->isFuture()) {
                throw new ApiException('lesson_changed', 409);
            }

            $session->update(['status' => $status, 'note' => $note, 'marked_at' => now()]);

            if ($status === 'teacher_missed') {
                $this->plan($subscription);
                $this->notifier->send($subscription->user, NoticeEvent::AcademyClassReturned, $this->facts($subscription, $session));

                return;
            }

            $period = $subscription->periods()->where('status', 'paid')->whereRaw('used + returned < classes')->orderBy('starts_on')->orderBy('id')->lockForUpdate()->first()
                ?? throw new ApiException('no_classes_left', 409);
            $worth = $period->worth($period->used + 1) - $period->worth($period->used);
            $period->increment('used');
            $session->update(['academy_period_id' => $period->id]);
            $this->earn($session, $period, $worth);
        });
    }

    /** To another time. The family and the teacher both get a message. */
    public function move(AcademySession $session, CarbonImmutable $starts): void
    {
        DB::transaction(function () use ($session, $starts): void {
            $changed = AcademySession::whereKey($session->id)->where('status', 'planned')->update(['starts_at' => $starts]);

            if ($changed === 0) {
                throw new ApiException('lesson_changed', 409);
            }

            $this->tellBoth($session->refresh(), NoticeEvent::AcademyClassMoved);
        });
    }

    /** In time, the class is not lost: another one is planned at the end. */
    public function cancel(AcademySession $session): void
    {
        DB::transaction(function () use ($session): void {
            $subscription = AcademySubscription::lockForUpdate()->findOrFail($session->academy_subscription_id);
            $changed = AcademySession::whereKey($session->id)->where('status', 'planned')
                ->where('starts_at', '>', now()->addHours($this->settings->get('academy.notice_hours')))->update(['status' => 'cancelled', 'marked_at' => now()]);

            if ($changed === 0) {
                throw new ApiException('too_late', 409);
            }

            $this->plan($subscription);
            $this->tellBoth($session->refresh(), NoticeEvent::AcademyClassCancelled);
        });
    }

    /** @param array{meeting_link: string, times: list<array{weekday: int, starts_at: string}>} $data */
    public function change(AcademySubscription $subscription, TutorProfile $tutor, array $data): void
    {
        DB::transaction(function () use ($subscription, $tutor, $data): void {
            $subscription = AcademySubscription::with(['user', 'course'])->lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->status === 'ended') {
                throw new ApiException('subscription_ended', 409);
            }

            $newTeacher = $subscription->tutor_profile_id !== $tutor->id;
            $subscription->update(['tutor_profile_id' => $tutor->id, 'meeting_link' => $data['meeting_link']]);
            $subscription->times()->delete();
            $subscription->times()->createMany($data['times']);
            $subscription->sessions()->where('status', 'planned')->where('starts_at', '>', now())->delete();
            $this->plan($subscription);
            AuditLog::record('academy.changed', $subscription, ['teacher' => $tutor->id]);
            $this->notifier->send($subscription->user, NoticeEvent::AcademyChanged, $this->facts($subscription));

            if ($newTeacher) {
                $this->notifier->send($tutor->user, NoticeEvent::AcademyAssigned, $this->facts($subscription));
            }
        });
    }

    /** The family stops: no next month. Paid classes are used up, or their money goes back. */
    public function stop(AcademySubscription $subscription, bool $refund, Refunds $refunds): void
    {
        DB::transaction(function () use ($subscription, $refund, $refunds): void {
            $subscription = AcademySubscription::lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->status === 'ended') {
                throw new ApiException('subscription_ended', 409);
            }

            Order::where('kind', OrderKind::AcademyMonth)->whereIn('item_id', $subscription->periods()->where('status', 'unpaid')->select('id'))
                ->where('status', OrderStatus::Pending)->update(['status' => OrderStatus::Expired]);
            $subscription->update(['end_reason' => 'left']);

            if ($refund) {
                foreach ($subscription->periods()->where('status', 'paid')->get() as $period) {
                    $order = Order::where('kind', OrderKind::AcademyMonth)->where('item_id', $period->id)->firstOrFail();
                    $amount = $period->price_minor - $order->refunded_minor - $period->worth($period->used);

                    if ($period->used + $period->returned < $period->classes && $amount > 0) {
                        $refunds->returnAll($order, 'academy_stopped', $amount);
                    }
                }
            }

            $this->endIfEmpty($subscription);
        });
    }

    /** Runs every morning: asks for the next month and ends what is over. */
    public function runDay(): void
    {
        AcademySubscription::where('status', 'active')->with(['user', 'course'])->eachById(fn (AcademySubscription $subscription) => rescue(fn () => DB::transaction(function () use ($subscription): void {
            $subscription = AcademySubscription::with(['user', 'course'])->lockForUpdate()->findOrFail($subscription->id);

            if ($this->endIfEmpty($subscription) || $subscription->end_reason === 'left' || ! $this->mayRenew($subscription)) {
                return;
            }

            $until = $this->paidUntil($subscription);

            if ($this->openOrder($subscription) === null && $until->addDays(self::END_DAYS)->isFuture()) {
                $this->order($subscription);
                $this->notifier->send($subscription->user, NoticeEvent::AcademyFeeDue, [...$this->facts($subscription), 'day' => $until->toDateString()]);
            } elseif ($until->isToday()) {
                $this->notifier->send($subscription->user, NoticeEvent::AcademyFeeDue, [...$this->facts($subscription), 'day' => $until->toDateString()]);
            }
        })));
    }

    private function endIfEmpty(AcademySubscription $subscription): bool
    {
        $until = $this->paidUntil($subscription);
        $over = $subscription->end_reason === 'left' || $until === null || $until->addDays(self::END_DAYS)->isPast();

        if (! $over || $subscription->classesLeft() > 0) {
            return false;
        }

        $subscription->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => $subscription->end_reason ?? 'not_paid']);
        $this->plan($subscription);

        return true;
    }

    /** The held money becomes the income of ILM and the teacher, in taka. */
    private function earn(AcademySession $session, AcademyPeriod $period, int $worth): void
    {
        $taka = intdiv($worth * $period->rate, 100);
        $teacher = intdiv($taka * $period->teacher_percent, 100);
        $this->ledger->post('academy_class', "academy:{$session->id}:held", $period->currency, [
            [Account::AcademyHeld, $worth, null], [Account::Exchange, -$worth, null],
        ]);
        $this->ledger->post('academy_class', "academy:{$session->id}:earned", 'BDT', [
            [Account::Exchange, $taka, null],
            [Account::TeacherShare, -$teacher, $session->tutorProfile->user_id],
            [Account::AcademyIncome, $teacher - $taka, null],
        ]);
    }

    private function order(AcademySubscription $subscription): Order
    {
        $period = $subscription->periods()->create([
            'classes' => $subscription->classes, 'price_minor' => $subscription->price_minor, 'currency' => $subscription->currency,
            'teacher_percent' => $subscription->teacher_percent, 'rate' => $this->settings->get('academy.'.strtolower($subscription->currency).'_rate'), 'status' => 'unpaid',
        ]);
        $course = $subscription->course;

        return $this->orders->open(
            $subscription->user, OrderKind::AcademyMonth, $period->id,
            ['en' => $course->title_en, 'bn' => $course->title_bn],
            ['en' => "{$subscription->classes} classes · {$subscription->student_name}", 'bn' => "{$subscription->classes}টি ক্লাস · {$subscription->student_name}"],
            $subscription->price_minor, $subscription->currency, now()->addDays(self::END_DAYS),
        );
    }

    private function tellBoth(AcademySession $session, NoticeEvent $event): void
    {
        $subscription = $session->subscription()->with(['user', 'course'])->firstOrFail();
        $facts = $this->facts($subscription, $session);
        $this->notifier->send($subscription->user, $event, $facts);
        $this->notifier->send($session->tutorProfile->user, $event, [...$facts, 'timezone' => 'Asia/Dhaka']);
    }

    /** @return array<string, int|string> */
    private function facts(AcademySubscription $subscription, ?AcademySession $session = null): array
    {
        return [
            'student' => $subscription->student_name, 'course' => $subscription->course->getAttribute('title_'.($subscription->user->locale === 'en' ? 'en' : 'bn')), 'timezone' => $subscription->timezone,
            ...($session === null ? [] : ['starts_at' => $session->starts_at->toIso8601String()]),
        ];
    }

    /** Of the months that ended lately: how many went on? */
    public static function retentionPercent(): ?int
    {
        $ended = AcademyPeriod::where('status', 'paid')->whereBetween('ends_on', [now()->subDays(60)->toDateString(), now()->subDays(1)->toDateString()])->get();
        $renewed = $ended->filter(fn (AcademyPeriod $period): bool => AcademyPeriod::where('academy_subscription_id', $period->academy_subscription_id)
            ->where('status', 'paid')->where('starts_on', '>', $period->starts_on)->exists());

        return $ended->isEmpty() ? null : (int) round(100 * $renewed->count() / $ended->count());
    }
}
