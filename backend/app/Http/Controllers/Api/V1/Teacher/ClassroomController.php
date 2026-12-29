<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Classes\Classrooms;
use App\Domain\Classes\ClassSessions;
use App\Domain\Classes\Coursework;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Classes\LiveRoom;
use App\Domain\Payments\Account;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\TutorSearch;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClassroomRequest;
use App\Http\Resources\ClassroomResource;
use App\Models\Assignment;
use App\Models\ClassAttendance;
use App\Models\ClassMaterial;
use App\Models\ClassPost;
use App\Models\Classroom;
use App\Models\ClassSession;
use App\Models\ClassTest;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\Submission;
use App\Models\TutorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A teacher's own classrooms. */
class ClassroomController extends Controller
{
    public function __construct(private readonly Classrooms $classrooms, private readonly ClassSessions $lessons) {}

    public function overview(Request $request, Settings $settings): JsonResponse
    {
        $tutor = TutorProfile::for($request->user());
        $mine = Classroom::where('tutor_profile_id', $tutor->id);
        $ids = $mine->clone()->select('id');
        $active = Enrolment::whereIn('classroom_id', $ids)->where('status', EnrolmentStatus::Active);
        $month = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->utc();

        return response()->json(['data' => [
            'live' => $mine->clone()->where('status', ClassroomStatus::Live)->count(),
            'students' => $active->count(),
            'earned_minor' => -(int) LedgerEntry::where('account', Account::TeacherShare)->where('user_id', $request->user()->id)
                ->whereHas('journal', fn (Builder $journal) => $journal->where('created_at', '>=', $month))->sum('amount_minor'),
            'fees_due' => $active->clone()->where('paid_until', '<', Enrolment::today())->count(),
            'to_check' => Submission::whereNull('checked_at')->whereIn('assignment_id', Assignment::whereIn('classroom_id', $ids)->select('id'))->count(),
            'next' => ClassSession::with('classroom')->whereIn('classroom_id', $ids)->ahead()->limit(5)->get()->map($this->lesson(...)),
            'level_ok' => $tutor->level >= TutorSearch::MIN_LEVEL,
            'gender' => $request->user()->gender,
            'rules' => collect($settings->group('classes'))->only(['teacher_percent', 'listing_fee_minor', 'payout_day']),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Classroom::where('tutor_profile_id', TutorProfile::for($request->user())->id)
            ->withTaken()->withCount('waitlist')->with(ClassroomResource::RELATIONS)->latest('id')->get()->map($this->card(...))]);
    }

    public function show(Request $request, Classroom $classroom): JsonResponse
    {
        $this->own($request, $classroom);
        $classroom = Classroom::withTaken()->withCount('waitlist')->with(ClassroomResource::RELATIONS)->findOrFail($classroom->id);
        $first = $classroom->copied_from_id ?? $classroom->id;
        $assignments = $classroom->assignments()->withCount(['submissions', 'submissions as unchecked' => fn (Builder $sent) => $sent->whereNull('checked_at')])->latest('due_at')->get();
        $tests = $classroom->tests()->withCount('attempts')->latest('opens_at')->get();

        return response()->json(['data' => [
            ...$this->card($classroom),
            'category_id' => $classroom->category_id,
            'class_level_id' => $classroom->class_level_id,
            'teacher_percent' => $classroom->teacher_percent,
            'students' => $this->rows($classroom->enrolments()->whereNot('status', EnrolmentStatus::Ended)->with(['classroom', 'classLevel'])->orderBy('student_name')->get()),
            'lessons' => $classroom->sessions()->where('starts_at', '>', now()->subWeeks(6))->with(['attendance', 'recordings' => fn ($video) => $video->watchable()])->orderBy('starts_at')->get()
                ->map(fn (ClassSession $session): array => [
                    ...$this->lesson($session->setRelation('classroom', $classroom)),
                    'present' => $session->attendance->where('is_present', true)->pluck('enrolment_id'),
                    'open' => LiveRoom::isOpen($session),
                    'recordings' => $session->recordings->map->only(['id', 'seconds']),
                    'marked' => $session->attendance->isNotEmpty(),
                ]),
            'materials' => $classroom->materials()->withCount('viewers')->latest('id')->get()
                ->map(fn (ClassMaterial $material): array => $material->only(['id', 'title', 'kind', 'link', 'size', 'viewers_count', 'created_at'])),
            'assignments' => $assignments->map(fn (Assignment $item): array => $item->only(['id', 'title', 'due_at', 'marks', 'submissions_count', 'unchecked'])),
            'tests' => $tests->map(fn (ClassTest $item): array => [...$item->only(['id', 'title', 'opens_at', 'closes_at', 'minutes', 'attempts_count']), 'count' => count($item->questions)]),
            'batches' => Classroom::where('tutor_profile_id', $classroom->tutor_profile_id)
                ->where(fn (Builder $any) => $any->whereKey($first)->orWhere('copied_from_id', $first))
                ->withTaken()->orderBy('id')->get()->map->only(['id', 'title', 'status', 'starts_on', 'seats', 'taken']),
            'posts' => $classroom->posts()->with('enrolment')->latest('id')->limit(20)->get()
                ->map(fn (ClassPost $post): array => [...$post->only(['id', 'body', 'created_at']), 'to' => $post->enrolment?->student_name]),
        ]]);
    }

    public function store(ClassroomRequest $request): JsonResponse
    {
        $classroom = $this->classrooms->open(TutorProfile::for($request->user()), $request->validated());

        return response()->json(['data' => ['id' => $classroom->id]], 201);
    }

    public function update(ClassroomRequest $request, Classroom $classroom): Response
    {
        $this->classrooms->update($this->own($request, $classroom), $request->validated());

        return response()->noContent();
    }

    public function submit(Request $request, Classroom $classroom): JsonResponse
    {
        return response()->json(['data' => ['order' => $this->classrooms->submit($this->own($request, $classroom))?->reference]]);
    }

    public function pause(Request $request, Classroom $classroom): Response
    {
        $this->classrooms->pause($this->own($request, $classroom), $request->validate(['paused' => ['required', 'boolean']])['paused']);

        return response()->noContent();
    }

    public function close(Request $request, Classroom $classroom): Response
    {
        $this->classrooms->close($this->own($request, $classroom));

        return response()->noContent();
    }

    public function copy(Request $request, Classroom $classroom): JsonResponse
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:120', new WithoutContact],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Enrolment::today()->toDateString()],
        ]);
        $copy = $this->classrooms->copy($classroom, CarbonImmutable::parse($data['starts_on']), $data['title']);

        return response()->json(['data' => ['id' => $copy->id]], 201);
    }

    /** All students of all classrooms. */
    public function students(Request $request): JsonResponse
    {
        $mine = Classroom::where('tutor_profile_id', TutorProfile::for($request->user())->id)->select('id');

        return response()->json(['data' => $this->rows(
            Enrolment::whereIn('classroom_id', $mine)->whereNot('status', EnrolmentStatus::Ended)->with(['classroom', 'classLevel'])->orderBy('student_name')->get(),
        )]);
    }

    public function schedule(Request $request): JsonResponse
    {
        $from = $request->validate(['from' => ['nullable', 'date_format:Y-m-d']])['from'] ?? null;
        $start = CarbonImmutable::parse($from ?? Enrolment::today()->toDateString(), 'Asia/Dhaka')->utc();
        $mine = Classroom::where('tutor_profile_id', TutorProfile::for($request->user())->id)->select('id');

        return response()->json(['data' => ClassSession::with('classroom')->whereIn('classroom_id', $mine)->whereNull('cancelled_at')
            ->where('starts_at', '>=', $start)->where('starts_at', '<', $start->addWeek())->orderBy('starts_at')->get()->map($this->lesson(...))]);
    }

    public function addLesson(Request $request, Classroom $classroom): Response
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'minutes' => ['required', 'integer', 'between:20,240'],
            'topic' => ['nullable', 'string', 'max:160'],
        ]);
        $starts = CarbonImmutable::parse("{$data['day']} {$data['time']}", 'Asia/Dhaka')->utc();

        if ($classroom->status !== ClassroomStatus::Live || $starts->isPast() || $starts->gt(now()->addMonths(3))) {
            throw new ApiException('lesson_changed', 409);
        }

        $this->lessons->add($classroom, $starts, (int) $data['minutes'], $data['topic'] ?? null);

        return response()->noContent(201);
    }

    public function updateLesson(Request $request, ClassSession $session): Response
    {
        $this->own($request, $session->classroom);
        $session->update($request->validate(['topic' => ['present', 'nullable', 'string', 'max:160']]));

        return response()->noContent();
    }

    public function cancelLesson(Request $request, ClassSession $session): Response
    {
        $this->own($request, $session->classroom);
        $this->lessons->cancel($session);

        return response()->noContent();
    }

    /** `present` lists the students who were there; everybody else was absent. */
    public function attendance(Request $request, ClassSession $session): Response
    {
        $this->own($request, $session->classroom);
        $present = $request->validate(['present' => ['present', 'array', 'max:200'], 'present.*' => ['integer']])['present'];

        if ($session->cancelled_at !== null || $session->starts_at->isFuture()) {
            throw new ApiException('lesson_changed', 409);
        }

        DB::transaction(function () use ($session, $present): void {
            $students = $session->classroom->enrolments()->inside()->where('created_at', '<=', $session->endsAt())->pluck('id')
                ->merge($session->attendance()->pluck('enrolment_id'))->unique();

            foreach ($students as $student) {
                $session->attendance()->updateOrCreate(['enrolment_id' => $student], ['is_present' => in_array($student, array_map(intval(...), $present), true)]);
            }
        });

        return response()->noContent();
    }

    public function post(Request $request, Classroom $classroom, Coursework $work): Response
    {
        $this->own($request, $classroom);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000', new WithoutContact],
            'enrolment_id' => ['nullable', 'integer'],
        ]);
        $student = isset($data['enrolment_id']) ? $classroom->enrolments()->inside()->findOrFail($data['enrolment_id']) : null;
        $work->post($classroom, $student, $data['body']);

        return response()->noContent(201);
    }

    /** @return array<string, mixed> */
    private function card(Classroom $classroom): array
    {
        return [
            ...(new ClassroomResource($classroom))->resolve(),
            'reference' => $classroom->reference(),
            'answer' => $classroom->answer,
            'waitlist' => $classroom->waitlist_count,
            'next_lesson' => $classroom->status === ClassroomStatus::Live ? $classroom->sessions()->ahead()->first()?->starts_at : null,
        ];
    }

    /** @return array<string, mixed> */
    private function lesson(ClassSession $session): array
    {
        return [
            ...$session->only(['id', 'starts_at', 'minutes', 'topic', 'classroom_id']), 'state' => $session->state(), 'open' => LiveRoom::isOpen($session),
            'title' => $session->classroom->title, 'audience' => $session->classroom->audience,
        ];
    }

    /**
     * @param  Collection<int, Enrolment>  $students
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $students): Collection
    {
        $ids = $students->pluck('id');
        $attendance = ClassAttendance::whereIn('enrolment_id', $ids)->selectRaw('enrolment_id, count(*) as lessons, sum(is_present) as present')
            ->groupBy('enrolment_id')->toBase()->get()->keyBy('enrolment_id');
        $handedIn = Submission::whereIn('enrolment_id', $ids)->selectRaw('enrolment_id, count(*) as sent')->groupBy('enrolment_id')->toBase()->pluck('sent', 'enrolment_id');
        $given = Assignment::whereIn('classroom_id', $students->pluck('classroom_id'))->selectRaw('classroom_id, count(*) as given')
            ->groupBy('classroom_id')->toBase()->pluck('given', 'classroom_id');

        return $students->map(fn (Enrolment $student): array => [
            ...$student->only(['id', 'student_name', 'joined_at', 'paid_until', 'classroom_id', 'end_reason']),
            'classroom' => $student->classroom->title,
            'class_level' => $student->classLevel?->name(),
            'state' => $student->state(),
            'attendance_percent' => isset($attendance[$student->id])
                ? (int) round(100 * $attendance[$student->id]->present / $attendance[$student->id]->lessons) : null,
            'homework' => ['sent' => (int) ($handedIn[$student->id] ?? 0), 'given' => (int) ($given[$student->classroom_id] ?? 0)],
        ])->values();
    }

    private function own(Request $request, Classroom $classroom): Classroom
    {
        abort_unless($classroom->tutorProfile->user_id === $request->user()->id, 404);

        return $classroom;
    }
}
