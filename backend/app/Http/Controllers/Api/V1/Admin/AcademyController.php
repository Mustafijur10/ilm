<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Academy\Countries;
use App\Domain\Academy\MeetingLink;
use App\Domain\Academy\Subscriptions;
use App\Domain\Academy\Trials;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Http\Resources\AcademySubscriptionResource;
use App\Models\AcademyCourse;
use App\Models\AcademyPlan;
use App\Models\AcademySession;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use App\Models\AuditLog;
use App\Models\Package;
use App\Models\TutorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademyController extends Controller
{
    public function __construct(private readonly Subscriptions $subscriptions) {}

    public function index(): JsonResponse
    {
        $today = CarbonImmutable::today('Asia/Dhaka');
        $day = AcademySession::whereBetween('starts_at', [$today->utc(), $today->addDay()->utc()->subSecond()]);
        $marked = AcademySession::whereIn('status', ['done', 'missed'])->where('starts_at', '>=', now()->subDays(30));
        $all = $marked->clone()->count();
        $active = AcademySubscription::where('status', 'active');

        return response()->json(['data' => [
            'stats' => [
                'students' => $active->clone()->count(),
                'countries' => $active->clone()->distinct()->count('country'),
                'today' => $day->clone()->whereNot('status', 'cancelled')->count(),
                'attendance_percent' => $all === 0 ? null : (int) round(100 * $marked->clone()->where('status', 'done')->count() / $all),
                'retention_percent' => Subscriptions::retentionPercent(),
                'to_mark' => AcademySession::where('status', 'planned')->where('starts_at', '<', now()->subHours(3))->count(),
            ],
            'today' => $day->clone()->with(['subscription.course', 'tutorProfile.user'])->orderBy('starts_at')->get()->map($this->session(...)),
            'late' => AcademySession::with(['subscription.course', 'tutorProfile.user'])->where('status', 'planned')->where('starts_at', '<', $today->utc())
                ->orderBy('starts_at')->limit(20)->get()->map($this->session(...)),
            'trials' => AcademyTrial::with(['course', 'tutorProfile.user'])->whereIn('status', ['new', 'scheduled', 'done', 'missed'])
                ->orderByRaw("field(status, 'new', 'scheduled', 'done', 'missed')")->latest('id')->limit(50)->get()->map(fn (AcademyTrial $trial): array => [
                    ...$trial->only(['id', 'name', 'phone', 'email', 'country', 'timezone', 'student_age', 'teacher_gender', 'message', 'status', 'starts_at', 'meeting_link', 'staff_note', 'created_at', 'academy_course_id', 'locale']),
                    'course' => $trial->course->getAttribute('title_'.app()->getLocale()),
                    'teacher' => $trial->tutorProfile === null ? null : ['id' => $trial->tutor_profile_id, 'name' => $trial->tutorProfile->user->name],
                ]),
        ]]);
    }

    public function students(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['waiting', 'active', 'ended'])], 'search' => ['nullable', 'string', 'max:60'], 'page' => ['nullable', 'integer']]);
        $page = AcademySubscription::with(AcademySubscriptionResource::RELATIONS)
            ->withCount(['sessions as done' => fn ($query) => $query->where('status', 'done'), 'sessions as missed' => fn ($query) => $query->where('status', 'missed')])
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($data['search'] ?? null, fn ($query, string $search) => $query->where(fn ($either) => $either->whereLike('student_name', "%{$search}%")
                ->orWhereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%"))))
            ->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(function (AcademySubscription $subscription): array {
                $all = $subscription->getAttribute('done') + $subscription->getAttribute('missed');

                return [
                    ...(new AcademySubscriptionResource($subscription))->resolve(),
                    'phone' => $subscription->user->phone,
                    'attendance_percent' => $all === 0 ? null : (int) round(100 * $subscription->getAttribute('done') / $all),
                    'paid_until' => $this->subscriptions->paidUntil($subscription)?->toDateString(),
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Verified teachers, for the list to choose from. */
    public function teachers(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:60'], 'gender' => ['nullable', Rule::in(['female', 'male'])]]);

        return response()->json(['data' => TutorProfile::with('user')->where('level', '>=', TutorSearch::MIN_LEVEL)
            ->whereHas('user', fn ($user) => $user->where('status', 'active')
                ->when($data['gender'] ?? null, fn ($query, string $gender) => $query->where('gender', $gender))
                ->when($data['search'] ?? null, fn ($query, string $search) => $query->whereLike('name', "%{$search}%")))
            ->orderByDesc('level')->orderByDesc('rating')->limit(12)->get()
            ->map(fn (TutorProfile $tutor): array => ['id' => $tutor->id, 'name' => $tutor->user->name, 'gender' => $tutor->user->gender, 'level' => $tutor->level])]);
    }

    public function schedule(Request $request, AcademyTrial $trial, Trials $trials): Response
    {
        $data = $request->validate([...$this->teacherRules(), 'starts' => ['required', 'date_format:Y-m-d\TH:i']]);
        $starts = $this->future($data['starts']);
        $trials->schedule($trial, $this->teacher($data['tutor_profile_id']), $starts, $data['meeting_link']);

        return response()->noContent();
    }

    public function finish(Request $request, AcademyTrial $trial, Trials $trials): Response
    {
        $data = $request->validate(['status' => ['required', Rule::in(['done', 'missed', 'closed'])], 'staff_note' => ['nullable', 'string', 'max:500']]);
        $trials->finish($trial, $data['status'], $data['staff_note'] ?? null);

        return response()->noContent();
    }

    public function enrol(Request $request): JsonResponse
    {
        $data = $request->validate([
            'academy_trial_id' => ['nullable', 'integer', 'exists:academy_trials,id'],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', new AnyPhone],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'locale' => ['required', Rule::in(['en', 'bn'])],
            'student_name' => ['required', 'string', 'min:2', 'max:100'],
            'student_age' => ['required', 'integer', 'between:4,90'],
            ...Countries::rules($request->string('country')->value()),
            'academy_course_id' => ['required', 'integer', 'exists:academy_courses,id'],
            'academy_plan_id' => ['required', 'integer', Rule::exists('academy_plans', 'id')->where('is_active', true)],
            'currency' => ['required', Rule::in(AcademyPlan::CURRENCIES)],
            ...$this->teacherRules(),
            ...$this->timeRules(),
        ]);
        $subscription = $this->subscriptions->enrol(
            [...$data, 'phone' => PhoneNumber::normalize($data['phone'])], AcademyPlan::findOrFail($data['academy_plan_id']),
            $this->teacher($data['tutor_profile_id']), isset($data['academy_trial_id']) ? AcademyTrial::find($data['academy_trial_id']) : null,
        );

        return response()->json(['data' => ['id' => $subscription->id]], 201);
    }

    /** Another teacher, other times or another link. */
    public function change(Request $request, AcademySubscription $subscription): Response
    {
        $data = $request->validate([...$this->teacherRules(), ...$this->timeRules()]);
        $this->subscriptions->change($subscription, $this->teacher($data['tutor_profile_id']), $data);

        return response()->noContent();
    }

    public function mark(Request $request, AcademySession $session): Response
    {
        $data = $request->validate(['status' => ['required', Rule::in(['done', 'missed', 'teacher_missed'])], 'note' => ['nullable', 'string', 'max:500']]);
        $this->subscriptions->mark($session, $data['status'], $data['note'] ?? null);
        AuditLog::record('academy.marked', $session, ['status' => $data['status']]);

        return response()->noContent();
    }

    public function move(Request $request, AcademySession $session): Response
    {
        $this->subscriptions->move($session, $this->future($request->validate(['starts' => ['required', 'date_format:Y-m-d\TH:i']])['starts']));

        return response()->noContent();
    }

    public function plans(): JsonResponse
    {
        return response()->json(['data' => [
            'plans' => AcademyPlan::orderBy('sort')->orderBy('id')->get(),
            'courses' => AcademyCourse::orderBy('sort')->orderBy('id')->get(),
        ]]);
    }

    /** New prices are for new students. */
    public function updatePlan(Request $request, AcademyPlan $plan): Response
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:60'], 'name_bn' => ['required', 'string', 'max:60'],
            'classes' => ['required', 'integer', 'between:1,31'], 'minutes' => ['required', 'integer', 'between:20,90'],
            'prices' => ['required', 'array:'.implode(',', AcademyPlan::CURRENCIES)],
            ...array_fill_keys(array_map(fn (string $currency): string => "prices.{$currency}", AcademyPlan::CURRENCIES), ['required', 'integer', 'between:100,1000000']),
            'is_popular' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
        ]);
        AuditLog::record('academy.plan_changed', $plan, ['from' => $plan->prices, 'to' => $data['prices']]);
        DB::transaction(function () use ($plan, $data): void {
            $plan->update($data);
            // The pricing page and the home page show the same price.
            Package::where('slug', "academy-{$plan->days_per_week}-days")
                ->update(['price_minor' => $data['prices']['USD'], 'classes_per_month' => $data['classes'], 'is_active' => $data['is_active']]);
        });

        return response()->noContent();
    }

    public function updateCourse(Request $request, AcademyCourse $course): Response
    {
        $text = fn (int $max): array => ['required', 'string', "max:{$max}"];
        $course->update($request->validate([
            'title_en' => $text(100), 'title_bn' => $text(100), 'body_en' => $text(300), 'body_bn' => $text(300),
            'ages_en' => $text(60), 'ages_bn' => $text(60), 'is_active' => ['required', 'boolean'],
        ]));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function session(AcademySession $session): array
    {
        return [
            ...$session->only(['id', 'starts_at', 'minutes', 'status']), 'student' => $session->subscription->student_name,
            'timezone' => $session->subscription->timezone, 'country' => $session->subscription->country,
            'course' => $session->subscription->course->getAttribute('title_'.app()->getLocale()), 'teacher' => $session->tutorProfile->user->name,
        ];
    }

    /** @return array<string, mixed> */
    private function teacherRules(): array
    {
        return ['tutor_profile_id' => ['required', 'integer'], 'meeting_link' => ['required', 'string', 'max:300', new MeetingLink]];
    }

    /** @return array<string, mixed> */
    private function timeRules(): array
    {
        return [
            'times' => ['required', 'array', 'min:1', 'max:7'],
            'times.*.weekday' => ['required', 'integer', 'between:0,6', 'distinct'],
            'times.*.starts_at' => ['required', 'date_format:H:i'],
        ];
    }

    private function teacher(int $id): TutorProfile
    {
        return TutorProfile::with('user')->where('level', '>=', TutorSearch::MIN_LEVEL)->findOrFail($id);
    }

    /** Staff type times on the clock of Bangladesh. */
    private function future(string $time): CarbonImmutable
    {
        $starts = CarbonImmutable::parse($time, 'Asia/Dhaka')->utc();
        validator(['starts' => $starts->toDateTimeString()], ['starts' => ['after:now']])->validate();

        return $starts;
    }
}
