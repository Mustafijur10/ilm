<?php

namespace App\Domain\Classes;

use App\Domain\Classes\Enums\Audience;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\TutorSearch;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Enrolment;
use App\Models\Order;
use App\Models\TutorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opens, reviews, pauses and closes classrooms. */
final readonly class Classrooms
{
    /** @var list<string> What a teacher may change after students joined. */
    private const array ALWAYS = ['title', 'about', 'chapters', 'chapters_done', 'is_recorded', 'seats'];

    public function __construct(
        private Settings $settings,
        private Orders $orders,
        private Refunds $refunds,
        private ClassSessions $sessions,
        private Enrolments $enrolments,
        private Notifier $notifier,
    ) {}

    /** @param array<string, mixed> $data Checked by ClassroomRequest. */
    public function open(TutorProfile $tutor, array $data): Classroom
    {
        $this->checkAudience($tutor, Audience::from($data['audience']));

        return DB::transaction(function () use ($tutor, $data): Classroom {
            $classroom = Classroom::create([
                ...collect($data)->except('times')->all(),
                'tutor_profile_id' => $tutor->id,
                'slug' => (Str::limit(Str::slug($data['title']), 80, '') ?: 'class').'-'.Str::lower(Str::random(6)),
                'teacher_percent' => $this->settings->get('classes.teacher_percent'),
                'status' => ClassroomStatus::Draft,
            ]);
            $classroom->times()->createMany($data['times']);

            return $classroom;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Classroom $classroom, array $data): void
    {
        DB::transaction(function () use ($classroom, $data): void {
            $classroom = Classroom::lockForUpdate()->findOrFail($classroom->id);
            $this->notClosed($classroom);
            $free = $classroom->status->isOpenForChanges();

            if ($free) {
                $this->checkAudience($classroom->tutorProfile, Audience::from($data['audience']));
            }

            if ($data['seats'] < Enrolments::holdingSeat($classroom->enrolments()->getQuery())->count()) {
                throw new ApiException('seats_taken', 409);
            }

            $classroom->update(collect($data)->only($free ? [...self::ALWAYS, 'audience', 'fee_minor', 'starts_on', 'category_id', 'class_level_id'] : self::ALWAYS)->all());
            $before = $classroom->times()->get(['weekday', 'starts_at', 'minutes'])->toArray();
            $classroom->times()->delete();
            $classroom->times()->createMany($data['times']);

            if ($classroom->status === ClassroomStatus::Live && $before != $classroom->times()->get(['weekday', 'starts_at', 'minutes'])->toArray()) {
                $this->sessions->replan($classroom);
            }
        });
    }

    /** @return Order|null The listing fee, when there is one to pay first. */
    public function submit(Classroom $classroom): ?Order
    {
        return DB::transaction(function () use ($classroom): ?Order {
            $classroom = Classroom::with('tutorProfile.user')->lockForUpdate()->findOrFail($classroom->id);

            if ($classroom->status !== ClassroomStatus::Draft) {
                throw new ApiException('classroom_changed', 409);
            }

            if ($classroom->tutorProfile->level < TutorSearch::MIN_LEVEL) {
                throw new ApiException('verify_first', 409);
            }

            $fee = $this->settings->get('classes.listing_fee_minor');

            if ($fee === 0 || $classroom->listing_paid_at !== null) {
                $classroom->update(['status' => ClassroomStatus::Review, 'submitted_at' => now()]);

                return null;
            }

            $open = Order::where('kind', OrderKind::ClassListing)->where('item_id', $classroom->id)
                ->where('status', OrderStatus::Pending)->where('expires_at', '>', now())->first();

            return $open ?? $this->orders->open(
                $classroom->tutorProfile->user, OrderKind::ClassListing, $classroom->id,
                ['en' => 'Classroom listing fee', 'bn' => 'ক্লাসরুম খোলার ফি'],
                ['en' => $classroom->title, 'bn' => $classroom->title], $fee,
            );
        });
    }

    public function decide(Classroom $classroom, bool $approve, ?string $answer): void
    {
        DB::transaction(function () use ($classroom, $approve, $answer): void {
            $classroom = Classroom::with('tutorProfile.user')->lockForUpdate()->findOrFail($classroom->id);

            if ($classroom->status !== ClassroomStatus::Review) {
                throw new ApiException('already_decided', 409);
            }

            $classroom->update($approve
                ? ['status' => ClassroomStatus::Live, 'approved_at' => now(), 'answer' => null]
                : ['status' => ClassroomStatus::Draft, 'answer' => $answer]);
            AuditLog::record($approve ? 'classroom.approved' : 'classroom.declined', $classroom);
            $this->notifier->send(
                $classroom->tutorProfile->user,
                $approve ? NoticeEvent::ClassroomApproved : NoticeEvent::ClassroomDeclined,
                ['class' => $classroom->title, 'classroom' => $classroom->id],
            );

            if ($approve) {
                $this->sessions->plan($classroom);
                $this->tellWaiting($classroom);
            }
        });
    }

    /** Nobody loses paid days: they are added when the classroom goes on. */
    public function pause(Classroom $classroom, bool $paused): void
    {
        DB::transaction(function () use ($classroom, $paused): void {
            $classroom = Classroom::lockForUpdate()->findOrFail($classroom->id);

            if ($classroom->status !== ($paused ? ClassroomStatus::Live : ClassroomStatus::Paused)) {
                throw new ApiException('classroom_changed', 409);
            }

            if ($paused) {
                $classroom->update(['status' => ClassroomStatus::Paused, 'paused_on' => Enrolment::today()]);
                $classroom->sessions()->ahead()->where('is_planned', true)->where('starts_at', '>', now())->reorder()->delete();
            } else {
                $this->enrolments->addDays($classroom, (int) $classroom->paused_on->diffInDays(Enrolment::today()));
                $classroom->update(['status' => ClassroomStatus::Live, 'paused_on' => null]);
                $this->sessions->plan($classroom);
            }

            AuditLog::record($paused ? 'classroom.paused' : 'classroom.resumed', $classroom);
            $this->tellStudents($classroom, $paused ? NoticeEvent::ClassPaused : NoticeEvent::ClassResumed);
        });
    }

    /** For good. Students get back what they paid for days that will not happen. */
    public function close(Classroom $classroom): void
    {
        DB::transaction(function () use ($classroom): void {
            $classroom = Classroom::lockForUpdate()->findOrFail($classroom->id);
            $this->notClosed($classroom);
            $lastDay = $classroom->paused_on ?? Enrolment::today();
            $this->tellStudents($classroom, NoticeEvent::ClassClosed);
            $classroom->update(['status' => ClassroomStatus::Closed, 'paused_on' => null]);
            $classroom->sessions()->ahead()->reorder()->update(['cancelled_at' => now()]);
            AuditLog::record('classroom.closed', $classroom);

            $classroom->enrolments()->whereNot('status', EnrolmentStatus::Ended)->get()
                ->each(fn (Enrolment $enrolment) => $this->enrolments->closeOne($enrolment, $lastDay, $this->refunds));
        });
    }

    /** The same class again for other students. */
    public function copy(Classroom $classroom, CarbonImmutable $starts, string $title): Classroom
    {
        return DB::transaction(function () use ($classroom, $starts, $title): Classroom {
            $copy = $classroom->replicate(['status', 'answer', 'submitted_at', 'approved_at', 'paused_on', 'chapters_done']);
            $copy->fill([
                'title' => $title,
                'slug' => (Str::limit(Str::slug($title), 80, '') ?: 'class').'-'.Str::lower(Str::random(6)),
                'copied_from_id' => $classroom->id,
                'teacher_percent' => $this->settings->get('classes.teacher_percent'),
                'starts_on' => $starts,
                'status' => ClassroomStatus::Draft,
            ])->save();
            $copy->times()->createMany($classroom->times()->get(['weekday', 'starts_at', 'minutes'])->toArray());

            return $copy;
        });
    }

    private function tellWaiting(Classroom $classroom): void
    {
        if ($classroom->copied_from_id === null) {
            return;
        }

        foreach ($classroom->newQuery()->findOrFail($classroom->copied_from_id)->waitlist()->whereNull('notified_at')->get() as $person) {
            $this->notifier->toPhone($person->phone, $person->locale, NoticeEvent::ClassOpened, ['class' => $classroom->title, 'slug' => $classroom->slug]);
            $person->update(['notified_at' => now()]);
        }
    }

    private function tellStudents(Classroom $classroom, NoticeEvent $event): void
    {
        $classroom->enrolments()->inside()->with('user')->get()->each(fn (Enrolment $enrolment) => $this->notifier->send(
            $enrolment->user, $event, ['class' => $classroom->title, 'enrolment' => $enrolment->id],
        ));
    }

    /** Girls-only classes are taught by female teachers. */
    private function checkAudience(TutorProfile $tutor, Audience $audience): void
    {
        if ($audience === Audience::Girls && $tutor->user->gender !== 'female') {
            throw new ApiException('female_teacher_only', 409);
        }
    }

    private function notClosed(Classroom $classroom): void
    {
        if ($classroom->status === ClassroomStatus::Closed) {
            throw new ApiException('classroom_changed', 409);
        }
    }
}
