<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Placements\Enums\EndReason;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Placements\PlacementFees;
use App\Domain\Placements\Placements;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Api\V1\Guardian\PlacementController as GuardianPlacementController;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlacementResource;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\FeeReviewRequest;
use App\Models\Placement;
use App\Models\PlacementCheckin;
use App\Models\Requirement;
use App\Models\Review;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlacementController extends Controller
{
    private const array TABS = ['all', 'check', 'reviews', 'waiting', 'due', 'overdue', 'settled'];

    public function __construct(private readonly Placements $placements, private readonly PlacementFees $fees) {}

    public function index(Request $request, Settings $settings): JsonResponse
    {
        $page = $this->filtered($request)
            ->with([...Placement::RELATIONS, 'checkins'])->latest('id')->paginate(25);
        $all = fn (): Builder => Placement::query()->manageableBy($request->user());
        $today = Placement::today();
        $unpaid = $all()->where('fee_status', FeeStatus::Due)->get(['id', 'starts_on', 'fee_minor', 'due_on', 'paused_at', 'rules']);
        $month = now('Asia/Dhaka')->startOfMonth()->toDateString();
        $paid = $all()->where('fee_status', FeeStatus::Paid)->where('settled_on', '>=', $month);
        $ages = ['0-25' => [], '26-35' => [], '36-45' => [], 'paused' => []];

        foreach ($unpaid as $placement) {
            $ages[match (true) {
                $placement->paused_at !== null => 'paused',
                $placement->age() <= 25 => '0-25',
                $placement->age() <= 35 => '26-35',
                default => '36-45',
            }][] = $placement->fee_minor;
        }

        $overdue = $unpaid->filter(fn (Placement $placement): bool => $placement->due_on->lt($today));
        $week = $unpaid->filter(fn (Placement $placement): bool => $placement->due_on->betweenIncluded($today, $today->addDays(7)));
        $collected = (int) $paid->clone()->sum('fee_minor');
        $owed = $overdue->sum('fee_minor');

        return response()->json([
            'data' => $page->getCollection()->map(fn (Placement $placement): array => $this->row($request, $placement)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'stats' => [
                'active' => $all()->where('status', PlacementStatus::Active)->count(),
                'week_minor' => $week->sum('fee_minor'),
                'week_count' => $week->count(),
                'overdue_minor' => $owed,
                'overdue_count' => $overdue->count(),
                'collected_minor' => $collected,
                'collected_percent' => $collected + $owed === 0 ? null : (int) round(100 * $collected / ($collected + $owed)),
                'to_check' => $all()->tap($this->needsCheck(...))->count(),
                'reviews' => $all()->whereHas('openReview')->count(),
            ],
            'ages' => array_map(fn (array $fees): array => ['amount_minor' => array_sum($fees), 'count' => count($fees)], $ages),
            'rules' => $settings->group('fees'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('placements.exported');
        $placements = $this->filtered($request)->with(Placement::RELATIONS)->orderBy('id');

        return response()->streamDownload(function () use ($placements): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Placement', 'Tutor', 'Guardian', 'Area', 'Salary', 'Fee', 'Started', 'Due', 'Status', 'Fee status'], escape: '');

            foreach ($placements->lazyById(500) as $placement) {
                fputcsv($file, array_map($this->cell(...), [
                    $placement->reference(), $placement->tutorProfile->user->name, $placement->guardian->name,
                    $placement->requirement->area?->name_en, (string) ($placement->salary_minor / 100), (string) ($placement->fee_minor / 100),
                    $placement->starts_on->toDateString(), $placement->due_on?->toDateString(), $placement->status->value, $placement->feeState(),
                ]), escape: '');
            }

            fclose($file);
        }, 'ilm-placements-'.now('Asia/Dhaka')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Our team heard from both sides that the tuition starts. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([...GuardianPlacementController::agreement(), 'application_id' => ['required', 'integer']]);
        $application = Application::whereIn('requirement_id', Requirement::query()->manageableBy($request->user())->select('id'))
            ->findOrFail($data['application_id']);
        $placement = $this->placements->start(
            $application, CarbonImmutable::parse($data['starts_on'], 'UTC'), (int) $data['salary_minor'], agreed: true,
        );

        return response()->json(['data' => ['id' => $placement->id, 'reference' => $placement->reference()]], 201);
    }

    /** Phone numbers for the call, and every look at them is logged. */
    public function contacts(Request $request, int $placement): JsonResponse
    {
        $found = $this->find($request, $placement)->load(['guardian', 'tutorProfile.user']);
        AuditLog::record('placement.contacts_viewed', $found);

        return response()->json(['data' => ['guardian' => $found->guardian->phone, 'tutor' => $found->tutorProfile->user->phone]]);
    }

    public function checkIn(Request $request, int $placement): Response
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([PlacementCheckin::WEEK_ONE, PlacementCheckin::FEE_CALL])],
            'outcome' => ['required', Rule::in(['going_well', 'problem', 'no_answer', 'will_pay'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->find($request, $placement)->checkins()->create([...$data, 'staff_id' => $request->user()->id]);

        return response()->noContent(201);
    }

    public function remind(Request $request, int $placement): Response
    {
        $this->fees->remind($this->find($request, $placement));

        return response()->noContent();
    }

    public function end(Request $request, int $placement): Response
    {
        $data = $request->validate(['reason' => ['required', Rule::enum(EndReason::class)], 'replace' => ['required', 'boolean']]);
        $this->placements->end($this->find($request, $placement), $request->user(), EndReason::from($data['reason']), (bool) $data['replace']);

        return response()->noContent();
    }

    public function decideFee(Request $request, int $placement): Response
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['keep', 'reduce', 'waive'])],
            'fee_minor' => ['nullable', 'required_if:decision,reduce', 'integer', 'min:100'],
            'answer' => ['required', 'string', 'max:500'],
        ]);
        $review = $this->find($request, $placement)->feeReviews()->where('status', FeeReviewRequest::OPEN)->firstOrFail();
        $this->fees->decideReview($review, match ($data['decision']) {
            'keep' => null,
            'reduce' => (int) $data['fee_minor'],
            'waive' => 0,
        }, $data['answer']);

        return response()->noContent();
    }

    public function hideReview(Request $request, int $placement): Response
    {
        $hide = $request->validate(['hide' => ['required', 'boolean']])['hide'];
        $review = Review::with('tutorProfile')->where('placement_id', $this->find($request, $placement)->id)->firstOrFail();
        $this->placements->hideReview($review, (bool) $hide);

        return response()->noContent();
    }

    /** @return Builder<Placement> */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate(['tab' => ['nullable', Rule::in(self::TABS)], 'search' => ['nullable', 'string', 'max:60']]);
        $today = Placement::today();

        return Placement::query()->manageableBy($request->user())
            ->when($data['search'] ?? null, function (Builder $query, string $text): void {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $query->where(fn (Builder $any) => $any
                    ->when(preg_match('/^PL-(\d{4,9})$/i', $text, $match), fn (Builder $one) => $one->orWhere('id', (int) $match[1] - 1000))
                    ->orWhereRelation('guardian', 'name', 'like', $like)
                    ->orWhereRelation('tutorProfile.user', 'name', 'like', $like));
            })
            ->tap(fn (Builder $query) => match ($data['tab'] ?? 'all') {
                'check' => $this->needsCheck($query),
                'reviews' => $query->whereHas('openReview'),
                'waiting' => $query->where('fee_status', FeeStatus::Waiting)->whereIn('status', [PlacementStatus::Active, PlacementStatus::Ended]),
                'due' => $query->where('fee_status', FeeStatus::Due)->where('due_on', '>=', $today),
                'overdue' => $query->where('fee_status', FeeStatus::Due)->where('due_on', '<', $today),
                'settled' => $query->whereIn('fee_status', [FeeStatus::Paid, FeeStatus::Waived]),
                default => $query,
            });
    }

    /** The first week is over, and nobody called yet. */
    private function needsCheck(Builder $query): void
    {
        $query->where('status', PlacementStatus::Active)->where('starts_on', '<=', Placement::today()->subDays(Placements::REVIEW_AFTER_DAYS))
            ->whereDoesntHave('checkins', fn (Builder $calls) => $calls
                ->where('kind', PlacementCheckin::WEEK_ONE)->whereNot('outcome', 'no_answer'));
    }

    /** @return array<string, mixed> */
    private function row(Request $request, Placement $placement): array
    {
        return [
            ...(new PlacementResource($placement))->withFee($request),
            'fee_review' => $placement->openReview?->only(['reason', 'note', 'created_at']),
            'review_hidden' => $placement->review?->hidden_at !== null,
            'checkins' => $placement->checkins->map->only(['kind', 'outcome', 'note', 'created_at']),
            'can_replace' => $placement->canBeReplaced(),
        ];
    }

    private function find(Request $request, int $id): Placement
    {
        return Placement::query()->manageableBy($request->user())->findOrFail($id);
    }

    /** Stops spreadsheets from running a name that looks like a formula. */
    private function cell(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'{$value}" : (string) $value;
    }
}
