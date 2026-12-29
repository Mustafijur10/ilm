<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Domain\Classes\ClassFile;
use App\Domain\Classes\Coursework;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\ClassMaterial;
use App\Models\Classroom;
use App\Models\ClassTest;
use App\Models\Enrolment;
use App\Models\Submission;
use App\Models\TestAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** What a teacher gives to a classroom: files, homework and tests. */
class WorkController extends Controller
{
    public function __construct(private readonly Coursework $work) {}

    public function addMaterial(Request $request, Classroom $classroom): Response
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'link' => ['nullable', 'required_without:file', 'url:https', 'max:500'],
            'file' => ['nullable', ...ClassFile::rules()],
        ]);
        $file = $request->hasFile('file') ? ClassFile::keep($request->file('file'), 'file', $classroom->id) : null;
        $classroom->materials()->create([
            'title' => $data['title'],
            'kind' => match (true) {
                $file === null => 'link',
                str_starts_with($file['mime'], 'video/') => 'video',
                str_starts_with($file['mime'], 'image/') => 'image',
                default => 'pdf',
            },
            ...$file ?? ['link' => $data['link']],
        ]);

        return response()->noContent(201);
    }

    public function removeMaterial(Request $request, ClassMaterial $material): Response
    {
        $this->own($request, $material->classroom);
        $material->delete();
        ClassFile::drop($material->path);

        return response()->noContent();
    }

    public function addAssignment(Request $request, Classroom $classroom): JsonResponse
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'marks' => ['nullable', 'integer', 'between:1,1000'],
            'due' => ['required', 'date_format:Y-m-d\TH:i'],
            'file' => ['nullable', ...ClassFile::rules()],
        ]);
        $due = $this->moment($data['due'], 'due');
        $file = $request->hasFile('file') ? Arr::except(ClassFile::keep($request->file('file'), 'file', $classroom->id), 'size') : [];
        $assignment = $this->work->assign($classroom, [...Arr::only($data, ['title', 'instructions', 'marks']), 'due_at' => $due, ...$file]);

        return response()->json(['data' => ['id' => $assignment->id]], 201);
    }

    /** The homework with the work of every student. */
    public function assignment(Request $request, Assignment $assignment): JsonResponse
    {
        $this->own($request, $assignment->classroom);
        $sent = $assignment->submissions()->with('enrolment')->oldest('submitted_at')->get();

        return response()->json(['data' => [
            ...$assignment->only(['id', 'classroom_id', 'title', 'instructions', 'marks', 'due_at']),
            'has_file' => $assignment->path !== null,
            'classroom' => $assignment->classroom->title,
            'submissions' => $sent->map(fn (Submission $work): array => [
                ...$work->only(['id', 'text', 'submitted_at', 'mark', 'feedback', 'checked_at']),
                'has_file' => $work->path !== null, 'student' => $work->enrolment->student_name, 'late' => $work->submitted_at->gt($assignment->due_at),
            ]),
            'missing' => $assignment->classroom->enrolments()->where('status', EnrolmentStatus::Active)
                ->whereNotIn('id', $sent->pluck('enrolment_id'))->orderBy('student_name')->pluck('student_name'),
        ]]);
    }

    public function removeAssignment(Request $request, Assignment $assignment): Response
    {
        $this->own($request, $assignment->classroom);

        // The work of students is not thrown away.
        if ($assignment->submissions()->exists()) {
            throw new ApiException('has_answers', 409);
        }

        $assignment->delete();
        ClassFile::drop($assignment->path);

        return response()->noContent();
    }

    public function check(Request $request, Submission $submission): Response
    {
        $assignment = $submission->assignment;
        $this->own($request, $assignment->classroom);
        $data = $request->validate([
            'mark' => [$assignment->marks === null ? 'prohibited' : 'required', 'integer', 'between:0,'.($assignment->marks ?? 0)],
            'feedback' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->work->check($submission, isset($data['mark']) ? (int) $data['mark'] : null, $data['feedback'] ?? null);

        return response()->noContent();
    }

    public function addTest(Request $request, Classroom $classroom): JsonResponse
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'opens' => ['required', 'date_format:Y-m-d\TH:i'],
            'closes' => ['required', 'date_format:Y-m-d\TH:i', 'after:opens'],
            'minutes' => ['required', 'integer', 'between:1,300'],
            'questions' => ['required', 'array', 'min:1', 'max:100'],
            'questions.*.text' => ['required', 'string', 'max:1000'],
            'questions.*.options' => ['required', 'array', 'min:2', 'max:6'],
            'questions.*.options.*' => ['required', 'string', 'max:300'],
            'questions.*.answer' => ['required', 'integer', 'min:0'],
        ]);

        foreach ($data['questions'] as $index => $question) {
            if ($question['answer'] >= count($question['options'])) {
                throw ValidationException::withMessages(["questions.{$index}.answer" => __('validation.in', ['attribute' => 'answer'])]);
            }
        }

        $test = $this->work->addTest($classroom, [
            ...Arr::only($data, ['title', 'minutes']),
            'opens_at' => CarbonImmutable::parse($data['opens'], 'Asia/Dhaka')->utc(),
            'closes_at' => $this->moment($data['closes'], 'closes'),
            'questions' => array_map(fn (array $question): array => [
                'text' => $question['text'], 'options' => array_values($question['options']), 'answer' => (int) $question['answer'],
            ], array_values($data['questions'])),
        ]);

        return response()->json(['data' => ['id' => $test->id]], 201);
    }

    public function test(Request $request, ClassTest $test): JsonResponse
    {
        $this->own($request, $test->classroom);
        $attempts = $test->attempts()->with('enrolment')->orderByDesc('score')->get();

        return response()->json(['data' => [
            ...$test->only(['id', 'classroom_id', 'title', 'opens_at', 'closes_at', 'minutes', 'questions']),
            'classroom' => $test->classroom->title,
            'attempts' => $attempts->map(fn (TestAttempt $attempt): array => [
                ...$attempt->only(['id', 'started_at', 'submitted_at', 'score']), 'student' => $attempt->enrolment->student_name,
            ]),
            'missing' => $test->classroom->enrolments()->where('status', EnrolmentStatus::Active)
                ->whereNotIn('id', $attempts->pluck('enrolment_id'))->orderBy('student_name')->get()->map(fn (Enrolment $student): string => $student->student_name),
        ]]);
    }

    public function removeTest(Request $request, ClassTest $test): Response
    {
        $this->own($request, $test->classroom);

        if ($test->attempts()->exists()) {
            throw new ApiException('has_answers', 409);
        }

        $test->delete();

        return response()->noContent();
    }

    /** Times are typed as Bangladesh time and have to be ahead. */
    private function moment(string $typed, string $field): CarbonImmutable
    {
        $moment = CarbonImmutable::parse($typed, 'Asia/Dhaka')->utc();

        if ($moment->isPast()) {
            throw ValidationException::withMessages([$field => __('validation.after', ['attribute' => $field, 'date' => now('Asia/Dhaka')->format('d.m.Y H:i')])]);
        }

        return $moment;
    }

    private function own(Request $request, Classroom $classroom): void
    {
        abort_unless($classroom->tutorProfile->user_id === $request->user()->id, 404);
    }
}
