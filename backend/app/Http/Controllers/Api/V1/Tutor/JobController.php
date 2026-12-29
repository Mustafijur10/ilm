<?php

namespace App\Http\Controllers\Api\V1\Tutor;

use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Matching\Applications;
use App\Domain\Matching\Matcher;
use App\Domain\Settings\FeeCalculator;
use App\Domain\Tutors\MatchScore;
use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\RequirementResource;
use App\Models\Application;
use App\Models\Requirement;
use App\Models\TutorProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class JobController extends Controller
{
    private const int PER_PAGE = 15;

    public function __construct(
        private readonly Matcher $matcher,
        private readonly Applications $applications,
        private readonly FeeCalculator $fees,
    ) {}

    /** Open jobs this tutor may take, best match first. */
    public function index(Request $request): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'between:1,1000']])['page'] ?? 1);
        $tutor = $this->tutor($request);
        $gender = $request->user()->gender;
        $jobs = Requirement::query()->openForTutors()
            ->when($tutor->teach_mode !== 'both', fn ($query) => $query->where('mode', $tutor->teach_mode))
            ->where(fn ($query) => $query->whereNull('tutor_gender')->orWhere('tutor_gender', $gender))
            ->whereHas('subjects', fn ($subject) => $subject->whereIn('categories.id', $tutor->subjects->pluck('category_id')))
            ->with(Requirement::RELATIONS)
            ->get()
            ->map(fn (Requirement $job): array => ['job' => $job, 'factors' => $this->matcher->factors($job, $tutor)])
            // A home too far away is no real offer.
            ->filter(fn (array $row): bool => $row['factors']['location'] !== 0.0)
            ->map(fn (array $row): array => [...$row, 'match' => MatchScore::percent($row['factors'])])
            ->sortBy([['match', 'desc'], fn (array $a, array $b): int => $b['job']->id <=> $a['job']->id]);
        $applied = Application::where('tutor_profile_id', $tutor->id)->pluck('status', 'requirement_id');

        return response()->json([
            'data' => $jobs->forPage($page, self::PER_PAGE)->values()->map(fn (array $row): array => [
                ...(new RequirementResource($row['job']))->resolve($request),
                'match' => $row['match'],
                'fee' => $this->fees->quote($row['job']->salary_minor, $tutor->level === TutorProfile::TRUSTED),
                'my_status' => $applied[$row['job']->id] ?? null,
            ]),
            'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($jobs->count() / self::PER_PAGE)), 'total' => $jobs->count()],
            // Explains an empty list to someone who is not verified yet.
            'can_apply' => TutorSearch::visible()->whereKey($tutor->id)->exists(),
            'paused' => $tutor->fees_paused_at !== null,
        ]);
    }

    public function show(Request $request, int $job): JsonResponse
    {
        $tutor = $this->tutor($request);
        $mine = Application::with('demo')->where('tutor_profile_id', $tutor->id)->where('requirement_id', $job)->first();
        $found = Requirement::with(Requirement::RELATIONS)
            ->when($mine === null, fn ($query) => $query->openForTutors())->findOrFail($job);

        return response()->json(['data' => [
            ...(new RequirementResource($found))->resolve($request),
            'match' => MatchScore::percent($this->matcher->factors($found, $tutor)),
            'fee' => $this->fees->quote($found->salary_minor, $tutor->level === TutorProfile::TRUSTED),
            'can_apply' => $this->matcher->allows($found, $tutor),
            'my_application' => $mine === null ? null : (new ApplicationResource($mine))->resolve($request),
        ]]);
    }

    public function apply(Request $request, int $job): Response
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500', new WithoutContact]]);
        $this->applications->apply(
            Requirement::query()->openForTutors()->findOrFail($job), $this->tutor($request), $data['message'] ?? null,
        );

        return response()->noContent(201);
    }

    public function applications(Request $request): AnonymousResourceCollection
    {
        return ApplicationResource::collection(
            Application::where('tutor_profile_id', $this->tutor($request)->id)
                ->with(['requirement.subjects', 'requirement.classLevel', 'requirement.curriculum', 'requirement.area', 'demo'])
                ->latest('id')->paginate(20),
        );
    }

    public function withdraw(Request $request, int $application): Response
    {
        $this->applications->withdraw(
            Application::where('tutor_profile_id', $this->tutor($request)->id)->findOrFail($application),
        );

        return response()->noContent();
    }

    private function tutor(Request $request): TutorProfile
    {
        return TutorProfile::for($request->user())->load(Matcher::TUTOR_RELATIONS);
    }
}
