<?php

namespace App\Http\Controllers\Api\V1\Guardian;

use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Placements\Enums\EndReason;
use App\Domain\Placements\PlacementFees;
use App\Domain\Placements\Placements;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlacementResource;
use App\Models\Application;
use App\Models\Placement;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Everything here is limited to the guardian's own placements. */
class PlacementController extends Controller
{
    public function __construct(private readonly Placements $placements) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Placement::where('guardian_id', $request->user()->id)
            ->with(Placement::RELATIONS)->latest('id')->limit(100)->get()
            ->map(fn (Placement $placement): array => (new PlacementResource($placement))->forGuardian($request))]);
    }

    /** The guardian chooses a shortlisted tutor. */
    public function store(Request $request, int $application): JsonResponse
    {
        $data = $request->validate(self::agreement());
        $found = Application::whereRelation('requirement', 'guardian_id', $request->user()->id)->findOrFail($application);
        $placement = $this->placements->start($found, CarbonImmutable::parse($data['starts_on'], 'UTC'), (int) $data['salary_minor']);

        return response()->json(['data' => ['id' => $placement->id, 'reference' => $placement->reference()]], 201);
    }

    /** @return array<string, list<mixed>> */
    public static function agreement(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:-14 days', 'before:+60 days'],
            'salary_minor' => ['required', 'integer', 'between:50000,10000000'],
        ];
    }

    public function salary(Request $request, int $placement, PlacementFees $fees): Response
    {
        $found = $this->find($request, $placement);
        $fees->salaryPaid($found, self::salaryDay($request, $found));

        return response()->noContent();
    }

    public static function salaryDay(Request $request, Placement $placement): CarbonImmutable
    {
        return CarbonImmutable::parse($request->validate(['paid_on' => [
            'required', 'date_format:Y-m-d', 'after_or_equal:'.$placement->starts_on->toDateString(),
            'before_or_equal:'.Placement::today()->toDateString(),
        ]])['paid_on'], 'UTC');
    }

    public function end(Request $request, int $placement): Response
    {
        $data = $request->validate(['reason' => ['required', Rule::enum(EndReason::class)], 'replace' => ['required', 'boolean']]);
        $this->placements->end($this->find($request, $placement), $request->user(), EndReason::from($data['reason']), (bool) $data['replace']);

        return response()->noContent();
    }

    public function review(Request $request, int $placement): Response
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000', new WithoutContact],
        ]);
        $this->placements->review($this->find($request, $placement), (int) $data['rating'], $data['comment'] ?? null);

        return response()->noContent(201);
    }

    private function find(Request $request, int $id): Placement
    {
        return Placement::where('guardian_id', $request->user()->id)->findOrFail($id);
    }
}
