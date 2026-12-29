<?php

namespace App\Http\Controllers\Api\V1\Tutor;

use App\Domain\Placements\Enums\EndReason;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Placements\Enums\ReviewReason;
use App\Domain\Placements\PlacementFees;
use App\Domain\Placements\Placements;
use App\Domain\Placements\Standing;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Api\V1\Guardian\PlacementController as GuardianPlacementController;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlacementResource;
use App\Models\Placement;
use App\Models\TutorProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Everything here is limited to the tutor's own placements. */
class PlacementController extends Controller
{
    public function __construct(private readonly Placements $placements, private readonly PlacementFees $fees) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->mine($request)->whereNot('status', PlacementStatus::Declined)
            ->with(Placement::RELATIONS)->latest('id')->limit(100)->get()
            ->map(fn (Placement $placement): array => (new PlacementResource($placement))->withFee($request))]);
    }

    public function dues(Request $request, Standing $standing, Settings $settings): JsonResponse
    {
        $all = $this->mine($request)->whereIn('status', [PlacementStatus::Active, PlacementStatus::Ended])
            ->with(Placement::RELATIONS)->latest('id')->limit(200)->get();
        $due = $all->where('fee_status', FeeStatus::Due);
        $paid = $all->where('fee_status', FeeStatus::Paid);
        $tutor = TutorProfile::for($request->user());

        return response()->json(['data' => [
            'rows' => $all->map(fn (Placement $placement): array => (new PlacementResource($placement))->withFee($request)),
            'due_minor' => $due->sum('fee_minor'),
            'due_count' => $due->count(),
            'next_due_on' => $due->min('due_on')?->toDateString(),
            'waiting' => $all->where('fee_status', FeeStatus::Waiting)->count(),
            'paid_minor' => $paid->sum('fee_minor'),
            'paid_count' => $paid->count(),
            'trusted' => [...$standing->progress($tutor), 'reached' => $tutor->level === TutorProfile::TRUSTED],
            'paused' => $tutor->fees_paused_at !== null,
            'rules' => $settings->group('fees'),
        ]]);
    }

    public function answer(Request $request, int $placement): Response
    {
        $accept = $request->validate(['accept' => ['required', 'boolean']])['accept'];
        $this->placements->answer($this->find($request, $placement), (bool) $accept);

        return response()->noContent();
    }

    public function salary(Request $request, int $placement): Response
    {
        $found = $this->find($request, $placement);
        $this->fees->salaryPaid($found, GuardianPlacementController::salaryDay($request, $found));

        return response()->noContent();
    }

    public function pay(Request $request, int $placement): JsonResponse
    {
        return response()->json(['data' => ['order' => $this->fees->pay($this->find($request, $placement))->reference]], 201);
    }

    public function askReview(Request $request, int $placement): Response
    {
        $data = $request->validate(['reason' => ['required', Rule::enum(ReviewReason::class)], 'note' => ['nullable', 'string', 'max:500']]);
        $this->fees->askReview($this->find($request, $placement), ReviewReason::from($data['reason']), $data['note'] ?? null);

        return response()->noContent(201);
    }

    public function end(Request $request, int $placement): Response
    {
        $reason = $request->validate(['reason' => ['required', Rule::enum(EndReason::class)]])['reason'];
        $this->placements->end($this->find($request, $placement), $request->user(), EndReason::from($reason));

        return response()->noContent();
    }

    /** @return Builder<Placement> */
    private function mine(Request $request): Builder
    {
        return Placement::query()->where('tutor_profile_id', TutorProfile::for($request->user())->id);
    }

    private function find(Request $request, int $id): Placement
    {
        return $this->mine($request)->findOrFail($id);
    }
}
