<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Safety\Enums\Outcome;
use App\Domain\Safety\Enums\Severity;
use App\Domain\Safety\Reports;
use App\Domain\Safety\Suspensions;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Placement;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportFile;
use App\Models\Suspension;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SafetyController extends Controller
{
    public function __construct(private readonly Reports $reports, private readonly Suspensions $suspensions) {}

    public function index(Request $request): JsonResponse
    {
        $tab = $request->validate(['tab' => ['nullable', Rule::in(['open', 'resolved'])]])['tab'] ?? 'open';
        $page = Report::with('about:id,name')
            ->when($tab === 'open', fn ($query) => $query->whereNull('resolved_at')
                ->orderByRaw("field(severity, 'high', 'medium', 'low')")->orderBy('due_at'))
            ->when($tab === 'resolved', fn ($query) => $query->whereNotNull('resolved_at')->orderByDesc('resolved_at'))
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map($this->row(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'stats' => $this->stats(),
        ]);
    }

    public function show(int $report): JsonResponse
    {
        $report = Report::with(['about.roles', 'reporter.roles', 'events.staff:id,name', 'files', 'placement'])->findOrFail($report);
        $person = fn (?User $user): ?array => $user === null ? null : [
            ...$user->only(['id', 'name', 'status']), 'role' => $user->role(), 'contact_paused' => $user->contact_paused_at !== null,
        ];

        return response()->json(['data' => [
            ...$this->row($report),
            'details' => $report->details,
            'reporter' => $person($report->reporter),
            'about_account' => $person($report->about),
            'placement' => $report->placement?->reference(),
            'placement_open' => $report->placement?->status->value === 'active',
            'paused_contact' => $report->paused_contact,
            'answer' => $report->answer,
            'files' => $report->files->modelKeys(),
            'events' => $report->events->map(fn (ReportEvent $event): array => [
                ...$event->only(['kind', 'note', 'created_at']), 'staff' => $event->staff?->name,
            ]),
            'earlier' => $report->about_user_id === null ? 0
                : Report::where('about_user_id', $report->about_user_id)->whereKeyNot($report->id)->count(),
        ]]);
    }

    /** Phone numbers of both sides, for the calls. Every look is written down. */
    public function contacts(int $report): JsonResponse
    {
        $report = Report::with('about')->findOrFail($report);
        AuditLog::record('report.contacts_viewed', $report);

        return response()->json(['data' => ['reporter' => $report->reporter_phone, 'about' => $report->about?->phone]]);
    }

    public function file(int $file): StreamedResponse
    {
        $file = ReportFile::findOrFail($file);
        AuditLog::record('report.file_viewed', Report::findOrFail($file->report_id));

        return Storage::disk('local')->response($file->path, headers: [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function note(Request $request, int $report): Response
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['note', 'called'])], 'note' => ['required', 'string', 'max:1000'],
        ]);
        $this->reports->addNote(Report::findOrFail($report), $data['kind'], $data['note']);

        return response()->noContent(201);
    }

    public function severity(Request $request, int $report): Response
    {
        $data = $request->validate(['severity' => ['required', Rule::enum(Severity::class)]]);
        $this->reports->changeSeverity(Report::findOrFail($report), Severity::from($data['severity']));

        return response()->noContent();
    }

    public function pause(Request $request, int $report): Response
    {
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];
        $this->reports->setPause(Report::findOrFail($report), (bool) $paused);

        return response()->noContent();
    }

    public function suspend(Request $request, int $report): Response
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
        $this->reports->suspend(Report::findOrFail($report), $reason);

        return response()->noContent();
    }

    public function resolve(Request $request, int $report): Response
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::enum(Outcome::class)], 'answer' => ['required', 'string', 'max:1000'],
        ]);
        $this->reports->resolve(Report::findOrFail($report), Outcome::from($data['outcome']), $data['answer']);

        return response()->noContent();
    }

    public function suspended(): JsonResponse
    {
        $open = Suspension::with(['user.roles', 'starter:id,name'])->whereNull('ended_at')
            ->whereRelation('user', 'status', AccountStatus::Suspended)->latest('id')->limit(100)->get();

        return response()->json(['data' => $open->map(fn (Suspension $suspension): array => [
            'user_id' => $suspension->user_id,
            'name' => $suspension->user->name,
            'role' => $suspension->user->role(),
            'reason' => $suspension->reason,
            'by' => $suspension->starter?->name,
            'created_at' => $suspension->created_at,
        ])]);
    }

    public function reopen(int $user): Response
    {
        $this->suspensions->end(User::findOrFail($user));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function row(Report $report): array
    {
        return [
            ...$report->only(['id', 'type', 'severity', 'due_at', 'resolved_at', 'outcome', 'created_at']),
            'reference' => $report->reference(),
            'by' => $report->reporter_name,
            'about' => $report->about->name ?? $report->about_text,
            'summary' => str($report->details)->squish()->limit(90)->toString(),
            'late' => $report->resolved_at === null && $report->due_at->isPast(),
        ];
    }

    /** @return array<string, int|float|null> */
    private function stats(): array
    {
        $since = now()->subDays(30);
        $done = Report::where('resolved_at', '>=', $since)->get(['created_at', 'due_at', 'resolved_at']);
        $started = Placement::whereIn('status', ['active', 'ended'])->where('starts_on', '>=', $since->toDateString())->count();

        return [
            'open' => Report::whereNull('resolved_at')->count(),
            'high' => Report::whereNull('resolved_at')->where('severity', Severity::High)->count(),
            'on_time_percent' => $done->isEmpty() ? null
                : (int) round(100 * $done->filter(fn (Report $report): bool => $report->resolved_at->lte($report->due_at))->count() / $done->count()),
            'average_hours' => $done->isEmpty() ? null
                : round($done->avg(fn (Report $report): float => $report->created_at->diffInMinutes($report->resolved_at)) / 60, 1),
            'per_placement_percent' => $started === 0 ? null
                : round(100 * Report::where('created_at', '>=', $since)->whereNotNull('placement_id')->count() / $started, 1),
        ];
    }
}
