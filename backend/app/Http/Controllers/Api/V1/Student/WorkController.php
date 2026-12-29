<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Domain\Classes\ClassFile;
use App\Domain\Classes\Coursework;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\ClassTest;
use App\Models\Enrolment;
use App\Models\TestAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Homework and tests. `enrolment` says which child it is about; without it the
 * first one in the classroom is taken.
 */
class WorkController extends Controller
{
    public function __construct(private readonly Coursework $work) {}

    public function assignment(Request $request, Assignment $assignment): JsonResponse
    {
        $enrolment = $this->seat($request, $assignment->classroom);
        $sent = $assignment->submissions()->where('enrolment_id', $enrolment->id)->first();

        return response()->json(['data' => [
            ...$assignment->only(['id', 'title', 'instructions', 'marks', 'due_at']),
            'has_file' => $assignment->path !== null,
            'classroom' => $assignment->classroom->title,
            'enrolment' => $enrolment->id,
            'student' => $enrolment->student_name,
            'submission' => $sent === null ? null : [...$sent->only(['id', 'text', 'submitted_at', 'mark', 'feedback', 'checked_at']), 'has_file' => $sent->path !== null],
        ]]);
    }

    public function handIn(Request $request, Assignment $assignment): Response
    {
        $enrolment = $this->seat($request, $assignment->classroom);
        $data = $request->validate([
            'text' => ['nullable', 'required_without:file', 'string', 'max:10000'],
            'file' => ['nullable', ...ClassFile::rules()],
        ]);
        $file = $request->hasFile('file') ? Arr::except(ClassFile::keep($request->file('file'), 'file', $assignment->classroom_id), 'size') : [];

        try {
            ClassFile::drop($this->work->handIn($assignment, $enrolment, ['text' => $data['text'] ?? null, ...$file]));
        } catch (Throwable $problem) {
            ClassFile::drop($file['path'] ?? null);

            throw $problem;
        }

        return response()->noContent();
    }

    public function test(Request $request, ClassTest $test): JsonResponse
    {
        $enrolment = $this->seat($request, $test->classroom);

        return $this->show($test, $enrolment, $test->attempts()->where('enrolment_id', $enrolment->id)->first());
    }

    public function start(Request $request, ClassTest $test): JsonResponse
    {
        $enrolment = $this->seat($request, $test->classroom);

        return $this->show($test, $enrolment, $this->work->startTest($test, $enrolment));
    }

    public function finish(Request $request, ClassTest $test): JsonResponse
    {
        $enrolment = $this->seat($request, $test->classroom);
        $answers = $request->validate([
            'answers' => ['present', 'array', 'max:'.count($test->questions)],
            'answers.*' => ['nullable', 'integer', 'between:0,9'],
        ])['answers'];

        return $this->show($test, $enrolment, $this->work->finishTest($test, $enrolment, array_map(
            fn (mixed $answer): ?int => $answer === null ? null : (int) $answer, $answers,
        )));
    }

    /** Questions appear once the student starts; right answers after the test closed for everybody. */
    private function show(ClassTest $test, Enrolment $enrolment, ?TestAttempt $attempt): JsonResponse
    {
        $over = $test->closes_at->isPast();
        $finished = $attempt !== null && ($attempt->submitted_at !== null || $attempt->ends_at->isPast());

        return response()->json(['data' => [
            ...$test->only(['id', 'title', 'opens_at', 'closes_at', 'minutes']),
            'classroom' => $test->classroom->title,
            'enrolment' => $enrolment->id,
            'student' => $enrolment->student_name,
            'questions' => $attempt === null ? [] : array_map(
                fn (array $question): array => $finished && $over ? $question : Arr::only($question, ['text', 'options']), $test->questions,
            ),
            'count' => count($test->questions),
            'seconds_left' => $attempt === null || $finished ? null : max(0, (int) now()->diffInSeconds($attempt->ends_at)),
            'finished' => $finished,
            'score' => $attempt?->score,
            'answers' => $finished ? $attempt->answers : null,
        ]]);
    }

    private function seat(Request $request, Classroom $classroom): Enrolment
    {
        $wanted = $request->integer('enrolment') ?: null;

        return $classroom->enrolments()->where('status', EnrolmentStatus::Active)->where('user_id', $request->user()->id)
            ->when($wanted, fn ($query, int $id) => $query->whereKey($id))->orderBy('id')->firstOrFail();
    }
}
