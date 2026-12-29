<?php

namespace App\Domain\Classes;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Exceptions\ApiException;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\ClassTest;
use App\Models\Enrolment;
use App\Models\Submission;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Homework, tests and messages of a classroom. */
final readonly class Coursework
{
    /** Slow connections get some seconds more to hand in a test. */
    private const int LATE_SECONDS = 30;

    public function __construct(private Notifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function assign(Classroom $classroom, array $data): Assignment
    {
        return DB::transaction(function () use ($classroom, $data): Assignment {
            $assignment = $classroom->assignments()->create($data);
            $this->tellAll($classroom, NoticeEvent::HomeworkAdded, ['title' => $assignment->title]);

            return $assignment;
        });
    }

    /**
     * Handing in again replaces the work until the teacher checked it.
     *
     * @param  array<string, mixed>  $work
     * @return string|null The file that is no longer needed.
     */
    public function handIn(Assignment $assignment, Enrolment $enrolment, array $work): ?string
    {
        return DB::transaction(function () use ($assignment, $enrolment, $work): ?string {
            $before = $assignment->submissions()->where('enrolment_id', $enrolment->id)->lockForUpdate()->first();

            if ($before?->checked_at !== null) {
                throw new ApiException('work_checked', 409);
            }

            $assignment->submissions()->updateOrCreate(['enrolment_id' => $enrolment->id], [...$work, 'submitted_at' => now()]);

            return isset($work['path']) ? $before?->path : null;
        });
    }

    public function check(Submission $submission, ?int $mark, ?string $feedback): void
    {
        DB::transaction(function () use ($submission, $mark, $feedback): void {
            $new = $submission->checked_at === null;
            $submission->update(['mark' => $mark, 'feedback' => $feedback, 'checked_at' => now()]);

            if ($new) {
                $this->tell($submission->enrolment->user, NoticeEvent::HomeworkChecked, $submission->assignment->classroom, $submission->enrolment, ['title' => $submission->assignment->title]);
            }
        });
    }

    /** @param array<string, mixed> $data */
    public function addTest(Classroom $classroom, array $data): ClassTest
    {
        return DB::transaction(function () use ($classroom, $data): ClassTest {
            $test = $classroom->tests()->create($data);
            $this->tellAll($classroom, NoticeEvent::HomeworkAdded, ['title' => $test->title]);

            return $test;
        });
    }

    /** Everybody has one try. Opening the page again goes on with it. */
    public function startTest(ClassTest $test, Enrolment $enrolment): TestAttempt
    {
        $attempt = $test->attempts()->where('enrolment_id', $enrolment->id)->first();

        if ($attempt !== null) {
            return $attempt;
        }

        if (now()->lt($test->opens_at) || now()->gte($test->closes_at)) {
            throw new ApiException('test_closed', 409);
        }

        return $test->attempts()->createOrFirst(['enrolment_id' => $enrolment->id], [
            'started_at' => now(), 'ends_at' => now()->addMinutes($test->minutes)->min($test->closes_at),
        ]);
    }

    /** @param list<int|null> $answers The chosen option of each question. */
    public function finishTest(ClassTest $test, Enrolment $enrolment, array $answers): TestAttempt
    {
        return DB::transaction(function () use ($test, $enrolment, $answers): TestAttempt {
            $attempt = $test->attempts()->where('enrolment_id', $enrolment->id)->lockForUpdate()->first()
                ?? throw new ApiException('test_closed', 409);

            if ($attempt->submitted_at !== null || $attempt->ends_at->addSeconds(self::LATE_SECONDS)->isPast()) {
                throw new ApiException('test_closed', 409);
            }

            $score = 0;

            foreach ($test->questions as $index => $question) {
                $score += ($answers[$index] ?? null) === $question['answer'] ? 1 : 0;
            }

            $attempt->update(['answers' => $answers, 'score' => $score, 'submitted_at' => now()]);

            return $attempt;
        });
    }

    /** To everybody, or to one student and the guardian. */
    public function post(Classroom $classroom, ?Enrolment $enrolment, string $text): void
    {
        DB::transaction(function () use ($classroom, $enrolment, $text): void {
            $classroom->posts()->create(['enrolment_id' => $enrolment?->id, 'body' => $text]);

            if ($enrolment === null) {
                $this->tellAll($classroom, NoticeEvent::ClassNews, ['text' => $text]);

                return;
            }

            $this->tell($enrolment->user, NoticeEvent::TeacherMessage, $classroom, $enrolment, ['text' => $text], sms: true);
            $guardian = $enrolment->user->studentProfile?->guardian_phone;

            if ($guardian !== null && $guardian !== $enrolment->user->phone) {
                $this->notifier->toPhone($guardian, $enrolment->user->locale, NoticeEvent::TeacherMessage, ['class' => $classroom->title, 'text' => $text]);
            }
        });
    }

    /** @param array<string, string> $facts */
    private function tellAll(Classroom $classroom, NoticeEvent $event, array $facts): void
    {
        $classroom->enrolments()->inside()->with('user')->get()
            ->each(fn (Enrolment $enrolment) => $this->tell($enrolment->user, $event, $classroom, $enrolment, $facts));
    }

    /** @param array<string, string> $facts */
    private function tell(User $user, NoticeEvent $event, Classroom $classroom, Enrolment $enrolment, array $facts, bool $sms = false): void
    {
        $this->notifier->send($user, $event, ['class' => $classroom->title, 'enrolment' => $enrolment->id, ...$facts], $sms);
    }
}
