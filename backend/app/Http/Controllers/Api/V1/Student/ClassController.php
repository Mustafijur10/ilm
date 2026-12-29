<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Classes\LiveRoom;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassroomResource;
use App\Models\Assignment;
use App\Models\ClassAttendance;
use App\Models\ClassMaterial;
use App\Models\ClassPost;
use App\Models\ClassSession;
use App\Models\ClassTest;
use App\Models\Enrolment;
use App\Models\StudentProfile;
use App\Models\Submission;
use App\Models\TestAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** The classes of a student, or of the children of a guardian. */
class ClassController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $inside = $this->inside($request);
        $next = $this->lessons($inside)->first();
        $work = $inside->flatMap(fn (Enrolment $enrolment): array => $this->work($enrolment)->where('done', false)->where('closed', false)->values()->all())
            ->sortBy('due_at')->values();
        $present = ClassAttendance::whereIn('enrolment_id', $inside->pluck('id'))->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('count(*) as lessons, coalesce(sum(is_present), 0) as present')->toBase()->first();
        $last = TestAttempt::with('test.classroom')->whereIn('enrolment_id', $inside->pluck('id'))->whereNotNull('submitted_at')->latest('submitted_at')->first();
        $fees = $inside->filter(fn (Enrolment $enrolment): bool => $this->mayRenew($enrolment));

        return response()->json(['data' => [
            'classes' => $inside->count(),
            'attendance_percent' => $present->lessons > 0 ? (int) round(100 * $present->present / $present->lessons) : null,
            'last_test' => $last === null ? null : ['score' => $last->score, 'total' => count($last->test->questions), 'title' => $last->test->classroom->title],
            'next_lesson' => $next,
            'work' => $work->take(8),
            'work_count' => $work->count(),
            'fees' => $fees->map(fn (Enrolment $enrolment): array => $this->seat($enrolment))->values(),
            'posts' => ClassPost::with('classroom.tutorProfile.user')->where(fn ($query) => $query
                ->whereIn('enrolment_id', $inside->pluck('id'))
                ->orWhere(fn ($all) => $all->whereNull('enrolment_id')->whereIn('classroom_id', $inside->pluck('classroom_id'))))
                ->latest('id')->limit(6)->get()->map($this->post(...)),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->enrolments()
            ->with(['classroom' => fn ($classroom) => $classroom->withTaken()->with(ClassroomResource::RELATIONS)])
            ->latest('id')->get()
            ->map(fn (Enrolment $enrolment): array => [...$this->seat($enrolment), 'classroom' => new ClassroomResource($enrolment->classroom)])]);
    }

    public function show(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->mine($request, $enrolment)->load(['classroom' => fn ($classroom) => $classroom->withTaken()->with(ClassroomResource::RELATIONS)]);
        $inside = $enrolment->isInside();
        $classroom = $enrolment->classroom;
        $present = $enrolment->attendance()->pluck('is_present', 'class_session_id');
        $since = $enrolment->joined_at ?? $enrolment->created_at;

        return response()->json(['data' => [
            ...$this->seat($enrolment),
            'classroom' => new ClassroomResource($classroom),
            'inside' => $inside,
            'lessons' => ! $inside ? [] : $classroom->sessions()->where('starts_at', '>=', $since->copy()->subDay())
                ->where('starts_at', '<', now()->addWeeks(2))->with(['recordings' => fn ($video) => $video->watchable()])->orderByDesc('starts_at')->limit(40)->get()
                ->filter(fn (ClassSession $session): bool => $enrolment->status !== EnrolmentStatus::Trial || $session->starts_at->lt($enrolment->trial_ends_at))
                ->map(fn (ClassSession $session): array => [...$session->only(['id', 'starts_at', 'minutes', 'topic']), 'state' => $session->state(), 'present' => $present[$session->id] ?? null, 'open' => LiveRoom::isOpen($session), 'recordings' => $session->recordings->map->only(['id', 'seconds'])])->values(),
            'materials' => ! $inside ? [] : $classroom->materials()->latest('id')->get()->map(fn (ClassMaterial $material): array => $material->only(['id', 'title', 'kind', 'link', 'size', 'created_at'])),
            'work' => $inside ? $this->work($enrolment)->sortByDesc('due_at')->values() : [],
            'posts' => $inside ? $classroom->posts()->with('classroom.tutorProfile.user')
                ->where(fn ($query) => $query->whereNull('enrolment_id')->orWhere('enrolment_id', $enrolment->id))
                ->latest('id')->limit(20)->get()->map($this->post(...)) : [],
        ]]);
    }

    /** Opens the order for the next month, or finds the one that is open. */
    public function pay(Request $request, Enrolment $enrolment, Enrolments $enrolments): JsonResponse
    {
        return response()->json(['data' => ['order' => $enrolments->renew($this->mine($request, $enrolment))->reference]]);
    }

    public function leave(Request $request, Enrolment $enrolment, Enrolments $enrolments): Response
    {
        $enrolments->leave($this->mine($request, $enrolment));

        return response()->noContent();
    }

    /** One week, from the given day. */
    public function schedule(Request $request): JsonResponse
    {
        $from = $request->validate(['from' => ['nullable', 'date_format:Y-m-d']])['from'] ?? null;
        $start = CarbonImmutable::parse($from ?? Enrolment::today()->toDateString(), 'Asia/Dhaka')->utc();

        return response()->json(['data' => $this->lessons($this->inside($request), $start, $start->addWeek())]);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->studentProfile;

        return response()->json(['data' => [
            ...$user->only(['name', 'phone', 'email', 'gender']),
            'class_level_id' => $profile?->class_level_id,
            'school' => $profile?->school,
            'guardian_name' => $profile?->guardian_name,
            'guardian_phone' => $profile?->guardian_phone,
        ]]);
    }

    public function updateProfile(Request $request): Response
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'school' => ['nullable', 'string', 'max:120'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_phone' => ['nullable', 'string', new AnyPhone],
        ]);
        $user->update(collect($data)->only(['name', 'email', 'gender'])->all());
        StudentProfile::updateOrCreate(['user_id' => $user->id], [
            ...collect($data)->only(['class_level_id', 'school', 'guardian_name'])->all(),
            'guardian_phone' => PhoneNumber::normalize($data['guardian_phone'] ?? null),
        ]);

        return response()->noContent();
    }

    /** @return Collection<int, Enrolment> */
    private function inside(Request $request): Collection
    {
        return $request->user()->enrolments()->inside()->with('classroom.tutorProfile.user')->get();
    }

    /**
     * @param  Collection<int, Enrolment>  $inside
     * @return Collection<int, array<string, mixed>>
     */
    private function lessons(Collection $inside, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Collection
    {
        $query = ClassSession::whereIn('classroom_id', $inside->pluck('classroom_id'));
        $sessions = $from === null ? $query->ahead()->limit(5)->get()
            : $query->whereNull('cancelled_at')->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->orderBy('starts_at')->get();

        return $sessions->flatMap(fn (ClassSession $session) => $inside->where('classroom_id', $session->classroom_id)
            ->filter(fn (Enrolment $enrolment): bool => $enrolment->status !== EnrolmentStatus::Trial || $session->starts_at->lt($enrolment->trial_ends_at))
            ->map(fn (Enrolment $enrolment): array => [
                ...$session->only(['id', 'starts_at', 'minutes', 'topic']),
                'state' => $session->state(),
                'open' => LiveRoom::isOpen($session),
                'title' => $enrolment->classroom->title,
                'audience' => $enrolment->classroom->audience,
                'teacher' => $enrolment->classroom->tutorProfile->user->name,
                'student' => $enrolment->student_name,
                'enrolment' => $enrolment->id,
            ]))->values();
    }

    /** @return Collection<int, array<string, mixed>> Homework and tests. People on trial see none. */
    private function work(Enrolment $enrolment): Collection
    {
        if ($enrolment->status !== EnrolmentStatus::Active) {
            return collect();
        }

        $about = ['enrolment' => $enrolment->id, 'classroom' => $enrolment->classroom->title, 'student' => $enrolment->student_name];
        $sent = Submission::where('enrolment_id', $enrolment->id)->get()->keyBy('assignment_id');
        $tried = $enrolment->attempts()->get()->keyBy('class_test_id');

        return collect([
            ...Assignment::where('classroom_id', $enrolment->classroom_id)->get()->map(fn (Assignment $item): array => [
                ...$about, ...$item->only(['id', 'title', 'due_at']), 'kind' => 'assignment', 'done' => isset($sent[$item->id]),
                'late' => $item->due_at->isPast(), 'closed' => $item->due_at->lt(now()->subWeeks(2)),
                'score' => $sent[$item->id]->mark ?? null, 'total' => $item->marks,
            ]),
            ...ClassTest::where('classroom_id', $enrolment->classroom_id)->get()->map(fn (ClassTest $item): array => [
                ...$about, ...$item->only(['id', 'title', 'opens_at']), 'due_at' => $item->closes_at, 'kind' => 'test',
                'done' => isset($tried[$item->id]) && ($tried[$item->id]->submitted_at !== null || $tried[$item->id]->ends_at->isPast()),
                'late' => false, 'closed' => $item->closes_at->isPast(),
                'score' => $tried[$item->id]->score ?? null, 'total' => count($item->questions),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    private function seat(Enrolment $enrolment): array
    {
        return [
            ...$enrolment->only(['id', 'student_name', 'paid_until', 'trial_ends_at', 'joined_at', 'end_reason']),
            'title' => $enrolment->classroom->title,
            'fee_minor' => $enrolment->classroom->fee_minor,
            'state' => $enrolment->state(),
            'may_renew' => $this->mayRenew($enrolment),
            'order' => $enrolment->status === EnrolmentStatus::Ended ? null : app(Enrolments::class)->openOrder($enrolment)?->reference,
        ];
    }

    private function mayRenew(Enrolment $enrolment): bool
    {
        return app(Enrolments::class)->mayRenew($enrolment);
    }

    /** @return array<string, mixed> */
    private function post(ClassPost $post): array
    {
        return [
            ...$post->only(['id', 'body', 'created_at']), 'personal' => $post->enrolment_id !== null,
            'author' => $post->classroom->tutorProfile->user->name, 'classroom' => $post->classroom->title,
        ];
    }

    private function mine(Request $request, Enrolment $enrolment): Enrolment
    {
        abort_unless($enrolment->user_id === $request->user()->id, 404);

        return $enrolment;
    }
}
