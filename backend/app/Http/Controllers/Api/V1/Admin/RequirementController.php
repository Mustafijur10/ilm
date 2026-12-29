<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Matching\Applications;
use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Matching\Matcher;
use App\Domain\Matching\Requirements;
use App\Domain\Tutors\MatchScore;
use App\Http\Controllers\Controller;
use App\Http\Requests\RequirementRequest;
use App\Http\Resources\RequirementResource;
use App\Models\Area;
use App\Models\Category;
use App\Models\MatchingOrder;
use App\Models\Requirement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class RequirementController extends Controller
{
    private const int CARDS = 20;

    /** Requirements without anyone suitable after this time need a person's help. */
    private const int STALE_HOURS = 24;

    public function __construct(private readonly Requirements $requirements, private readonly Applications $applications) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['area_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer']]);
        $visible = fn (): Builder => Requirement::query()->manageableBy($request->user())
            ->when($data['area_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereIn('area_id', Area::withInside([(int) $id])))
            ->when($data['category_id'] ?? null, fn (Builder $query, int|string $id) => $query
                ->whereHas('subjects.parent', fn (Builder $sub) => $sub->where('parent_id', $id)));
        $columns = [
            'needs_match' => fn (Builder $query) => $query->whereIn('status', [RequirementStatus::Open, RequirementStatus::Waitlisted])
                ->whereDoesntHave('applications', $this->alive(...)),
            'applications' => fn (Builder $query) => $query->where('status', RequirementStatus::Open)->whereHas('applications', $this->alive(...)),
            'shortlisted' => fn (Builder $query) => $query->where('status', RequirementStatus::Shortlisted),
            'demo' => fn (Builder $query) => $query->where('status', RequirementStatus::Demo),
            'started' => fn (Builder $query) => $query->where('status', RequirementStatus::Started),
        ];

        return response()->json([
            'data' => array_map(function (\Closure $column) use ($visible, $request): array {
                $query = $visible()->tap($column);

                return [
                    'count' => $query->clone()->count(),
                    'cards' => $query->with([...Requirement::RELATIONS, 'applications.demo', 'assisted'])->oldest('created_at')->limit(self::CARDS)->get()
                        ->map(fn (Requirement $requirement): array => $this->card($request, $requirement)),
                ];
            }, $columns),
            'open' => $visible()->whereIn('status', RequirementStatus::active())->count(),
            'stale' => $visible()->tap($columns['needs_match'])->where('created_at', '<', now()->subHours(self::STALE_HOURS))->count(),
            'categories' => Category::where('kind', 'category')->where('status', 'live')->orderBy('sort')->get()
                ->map(fn (Category $category): array => ['id' => $category->id, 'name' => $category->name()]),
        ]);
    }

    public function show(Request $request, int $requirement, Matcher $matcher): JsonResponse
    {
        $found = $this->find($request, $requirement)->load([...Requirement::RELATIONS, 'guardian', 'applications.demo', 'assisted']);
        $applied = $found->applications->keyBy('tutor_profile_id');

        return response()->json(['data' => [
            ...$this->card($request, $found),
            'guardian' => $found->guardian->only(['name', 'phone']),
            'candidates' => $matcher->candidates($found, 15)->map(fn (array $row): array => [
                'id' => $row['tutor']->id,
                'slug' => $row['tutor']->slug,
                'name' => $row['tutor']->user->name,
                'gender' => $row['tutor']->user->gender,
                'institution' => $row['tutor']->institution,
                'areas' => $row['tutor']->areas->map->name(),
                'percent' => $row['percent'],
                'points' => MatchScore::points($row['factors']),
                'application' => $applied[$row['tutor']->id]?->status ?? null,
                'application_id' => $applied[$row['tutor']->id]?->id ?? null,
                'priority' => (bool) $row['tutor']->priority_until?->isFuture(),
            ]),
        ]]);
    }

    public function store(RequirementRequest $request): JsonResponse
    {
        $caller = $request->caller();
        $requirement = $this->requirements->postByPhone($caller['phone'], $caller['name'], $request->validated());

        return response()->json(['data' => ['id' => $requirement->id, 'reference' => $requirement->reference()]], 201);
    }

    public function suggest(Request $request, int $requirement): Response
    {
        $ids = $request->validate([
            'tutor_ids' => ['required', 'array', 'max:5'],
            'tutor_ids.*' => ['integer', 'distinct'],
        ])['tutor_ids'];
        $this->applications->suggest($this->find($request, $requirement), array_map(intval(...), $ids));

        return response()->noContent();
    }

    public function close(Request $request, int $requirement): Response
    {
        $reason = $request->validate(['reason' => ['required', Rule::in(['found_elsewhere', 'not_needed', 'unreachable', 'other'])]])['reason'];
        $this->requirements->close($this->find($request, $requirement), $reason);

        return response()->noContent();
    }

    private function find(Request $request, int $id): Requirement
    {
        return Requirement::query()->manageableBy($request->user())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function card(Request $request, Requirement $requirement): array
    {
        $alive = $requirement->applications->reject(fn ($application): bool => $application->status === ApplicationStatus::Withdrawn);

        return [
            ...(new RequirementResource($requirement))->resolve($request),
            'assisted_due_at' => $requirement->assisted?->status === MatchingOrder::WORKING ? $requirement->assisted->due_at : null,
            'replacement_due_at' => $requirement->replacement_due_at,
            'applied' => $alive->count(),
            'shortlisted' => $alive->filter(fn ($application): bool => $application->status->sharesContact())->count(),
            'demo_at' => $alive->pluck('demo.starts_at')->filter()->min(),
        ];
    }

    private function alive(Builder $query): void
    {
        $query->whereNotIn('status', [ApplicationStatus::Withdrawn]);
    }
}
