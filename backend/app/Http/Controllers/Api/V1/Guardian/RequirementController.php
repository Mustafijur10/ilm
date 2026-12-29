<?php

namespace App\Http\Controllers\Api\V1\Guardian;

use App\Domain\Matching\Applications;
use App\Domain\Matching\AssistedMatching;
use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Requirements;
use App\Http\Controllers\Controller;
use App\Http\Requests\RequirementRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\RequirementResource;
use App\Models\Application;
use App\Models\Package;
use App\Models\Requirement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Everything here is limited to the guardian's own requirements. */
class RequirementController extends Controller
{
    public function __construct(private readonly Requirements $requirements, private readonly Applications $applications) {}

    public function index(Request $request): JsonResponse
    {
        $list = Requirement::where('guardian_id', $request->user()->id)
            ->with(Requirement::RELATIONS)
            ->withCount(['applications' => fn ($query) => $query->whereNotIn('status', [ApplicationStatus::Withdrawn])])
            ->latest('id')->limit(50)->get();

        return response()->json(['data' => $list->map(fn (Requirement $requirement): array => [
            ...(new RequirementResource($requirement))->resolve($request),
            'applications' => $requirement->applications_count,
        ])]);
    }

    public function store(RequirementRequest $request): JsonResponse
    {
        $requirement = $this->requirements->post($request->user(), $request->validated());

        return response()->json(['data' => [
            'id' => $requirement->id, 'reference' => $requirement->reference(), 'status' => $requirement->status,
        ]], 201);
    }

    public function show(Request $request, int $requirement): JsonResponse
    {
        $found = $this->find($request, $requirement)->load([...Requirement::RELATIONS, 'assisted.package']);
        $applications = $found->applications()->whereNot('status', ApplicationStatus::Withdrawn)
            ->with(['tutorProfile.user', 'tutorProfile.areas', 'tutorProfile.subjects.category', 'tutorProfile.subjects.classLevels', 'demo'])
            ->orderByRaw("status = 'declined'")->orderByRaw("status = 'shortlisted' desc")
            ->orderByDesc('match_percent')->orderBy('id')->get();

        return response()->json(['data' => [
            ...(new RequirementResource($found))->resolve($request),
            'assisted' => $found->assisted === null ? null : [
                ...$found->assisted->only(['status', 'due_at']), 'name' => $found->assisted->package->name(),
            ],
            'applications' => ApplicationResource::collection($applications)->resolve($request),
        ]]);
    }

    public function close(Request $request, int $requirement): Response
    {
        $data = $request->validate(['reason' => ['required', Rule::in(['found_elsewhere', 'not_needed', 'other'])]]);
        $this->requirements->close($this->find($request, $requirement), $data['reason']);

        return response()->noContent();
    }

    public function decide(Request $request, int $requirement, int $application): Response
    {
        $shortlist = $request->validate(['shortlist' => ['required', 'boolean']])['shortlist'];
        $found = $this->application($request, $requirement, $application);
        $shortlist ? $this->applications->shortlist($found) : $this->applications->decline($found);

        return response()->noContent();
    }

    /** Pays for tutors picked by our team. */
    public function buyMatching(Request $request, int $requirement, AssistedMatching $matching): JsonResponse
    {
        $slug = $request->validate(['package' => ['required', 'string', 'max:40']])['package'];
        $package = Package::where('group', 'matching')->where('is_active', true)->where('slug', $slug)->firstOrFail();
        $order = $matching->buy($this->find($request, $requirement), $package);

        return response()->json(['data' => ['order' => $order->reference]], 201);
    }

    private function find(Request $request, int $id): Requirement
    {
        return Requirement::where('guardian_id', $request->user()->id)->findOrFail($id);
    }

    private function application(Request $request, int $requirement, int $id): Application
    {
        return $this->find($request, $requirement)->applications()->findOrFail($id);
    }
}
