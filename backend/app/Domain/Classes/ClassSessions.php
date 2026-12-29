<?php

namespace App\Domain\Classes;

use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Exceptions\ApiException;
use App\Models\Classroom;
use App\Models\ClassSession;
use App\Models\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The lessons of a classroom, planned four weeks ahead from its weekly times. */
final readonly class ClassSessions
{
    private const int WEEKS_AHEAD = 4;

    public function __construct(private Notifier $notifier) {}

    /** Safe to run again: lessons that exist, also cancelled ones, stay as they are. */
    public function plan(Classroom $classroom): void
    {
        $times = $classroom->times()->get();
        $today = Enrolment::today();
        $first = $classroom->starts_on->max($today);
        $rows = [];

        for ($day = $first; $day->lt($today->addWeeks(self::WEEKS_AHEAD)); $day = $day->addDay()) {
            foreach ($times->where('weekday', $day->dayOfWeek) as $time) {
                $starts = CarbonImmutable::parse("{$day->toDateString()} {$time->starts_at}", 'Asia/Dhaka')->utc();

                if ($starts->isFuture()) {
                    $rows[] = ['classroom_id' => $classroom->id, 'starts_at' => $starts, 'minutes' => $time->minutes, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }

        ClassSession::insertOrIgnore($rows);
    }

    /** After the weekly times changed. */
    public function replan(Classroom $classroom): void
    {
        $classroom->sessions()->ahead()->where('is_planned', true)->whereNull('started_at')->where('starts_at', '>', now())
            ->reorder()->delete();
        $this->plan($classroom);
    }

    /** Runs every night. */
    public function planAll(): void
    {
        Classroom::where('status', ClassroomStatus::Live)->eachById(fn (Classroom $classroom) => rescue(fn () => $this->plan($classroom)));
    }

    public function add(Classroom $classroom, CarbonImmutable $starts, int $minutes, ?string $topic): ClassSession
    {
        return DB::transaction(function () use ($classroom, $starts, $minutes, $topic): ClassSession {
            if ($classroom->sessions()->where('starts_at', $starts)->exists()) {
                throw new ApiException('lesson_exists', 409);
            }

            $session = $classroom->sessions()->create([
                'starts_at' => $starts, 'minutes' => $minutes, 'topic' => $topic, 'is_planned' => false,
            ]);
            $this->tell($classroom, NoticeEvent::LessonAdded, $session);

            return $session;
        });
    }

    public function cancel(ClassSession $session): void
    {
        DB::transaction(function () use ($session): void {
            $changed = ClassSession::whereKey($session->id)->whereNull('cancelled_at')->whereNull('started_at')
                ->where('starts_at', '>', now())->update(['cancelled_at' => now()]);

            if ($changed === 0) {
                throw new ApiException('lesson_changed', 409);
            }

            $this->tell($session->classroom, NoticeEvent::LessonCancelled, $session);
        });
    }

    private function tell(Classroom $classroom, NoticeEvent $event, ClassSession $session): void
    {
        $classroom->enrolments()->inside()->with('user')->get()->each(fn (Enrolment $enrolment) => $this->notifier->send(
            $enrolment->user, $event,
            ['class' => $classroom->title, 'enrolment' => $enrolment->id, 'starts_at' => $session->starts_at->toIso8601String()],
        ));
    }
}
