<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Classes\Classrooms;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassroomResource;
use App\Models\ClassPost;
use App\Models\Classroom;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ClassController extends Controller
{
    public function __construct(private readonly Classrooms $classrooms) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(ClassroomStatus::class)],
            'search' => ['nullable', 'string', 'max:60'],
        ]);
        $page = Classroom::withTaken()->with(ClassroomResource::RELATIONS)
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status), fn (Builder $query) => $query->whereNot('status', ClassroomStatus::Draft))
            ->when($data['search'] ?? null, function (Builder $query, string $text): void {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $query->where(fn (Builder $any) => $any->where('title', 'like', $like)->orWhereRelation('tutorProfile.user', 'name', 'like', $like));
            })
            ->orderByRaw("status = 'review' desc")->latest('id')->paginate(25);
        $live = Classroom::where('status', ClassroomStatus::Live);
        $seats = (int) $live->sum('seats');
        $students = Enrolment::where('status', EnrolmentStatus::Active);
        $month = $this->month(null);

        return response()->json([
            'data' => $page->getCollection()->map($this->row(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'stats' => [
                'live' => $live->count(),
                'review' => Classroom::where('status', ClassroomStatus::Review)->count(),
                'students' => $students->count(),
                'seats_percent' => $seats === 0 ? null : (int) round(100 * $students->clone()->whereIn('classroom_id', $live->clone()->select('id'))->count() / $seats),
                'income_minor' => $this->sum(Account::ClassIncome, $month) + $this->sum(Account::TeacherShare, $month),
                'refunds' => Refund::where('status', RefundStatus::Open)->whereRelation('order', 'kind', OrderKind::ClassMonth)->count(),
            ],
        ]);
    }

    public function show(Classroom $classroom): JsonResponse
    {
        $classroom = Classroom::withTaken()->with(ClassroomResource::RELATIONS)->findOrFail($classroom->id);

        return response()->json(['data' => [
            ...$this->row($classroom),
            'answer' => $classroom->answer,
            'lessons_done' => $classroom->sessions()->done()->count(),
            'lessons_cancelled' => $classroom->sessions()->whereNotNull('cancelled_at')->count(),
            'students' => $classroom->enrolments()->whereNot('status', EnrolmentStatus::Ended)->orderBy('student_name')->get()
                ->map(fn (Enrolment $student): array => [...$student->only(['id', 'student_name', 'paid_until']), 'state' => $student->state()]),
            'posts' => $classroom->posts()->with('enrolment')->latest('id')->limit(30)->get()
                ->map(fn (ClassPost $post): array => [...$post->only(['id', 'body', 'created_at']), 'to' => $post->enrolment?->student_name]),
        ]]);
    }

    public function decide(Request $request, Classroom $classroom): Response
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'answer' => ['nullable', 'required_if:approve,false', 'string', 'max:500'],
        ]);
        $this->classrooms->decide($classroom, $data['approve'], $data['answer'] ?? null);

        return response()->noContent();
    }

    public function pause(Request $request, Classroom $classroom): Response
    {
        $this->classrooms->pause($classroom, $request->validate(['paused' => ['required', 'boolean']])['paused']);

        return response()->noContent();
    }

    public function close(Classroom $classroom): Response
    {
        $this->classrooms->close($classroom);

        return response()->noContent();
    }

    /** What each teacher and ILM earned from classes in one month. */
    public function revenue(Request $request): JsonResponse
    {
        $month = $this->month($request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null);
        $rows = LedgerEntry::query()
            ->join('ledger_journals', 'ledger_journals.id', '=', 'ledger_entries.journal_id')
            ->join('orders', 'orders.id', '=', 'ledger_journals.order_id')
            ->join('enrolment_periods', 'enrolment_periods.id', '=', 'orders.item_id')
            ->join('enrolments', 'enrolments.id', '=', 'enrolment_periods.enrolment_id')
            ->join('classrooms', 'classrooms.id', '=', 'enrolments.classroom_id')
            ->join('tutor_profiles', 'tutor_profiles.id', '=', 'classrooms.tutor_profile_id')
            ->join('users', 'users.id', '=', 'tutor_profiles.user_id')
            ->where('orders.kind', OrderKind::ClassMonth)
            ->whereIn('ledger_entries.account', [Account::TeacherShare, Account::ClassIncome])
            ->where('ledger_journals.created_at', '>=', $month)->where('ledger_journals.created_at', '<', $month->setTimezone('Asia/Dhaka')->addMonth()->utc())
            ->groupBy('users.id', 'users.name')->orderByRaw('sum(ledger_entries.amount_minor)')
            ->selectRaw('users.id, users.name, count(distinct classrooms.id) as classes, count(distinct enrolments.id) as students,
                -sum(ledger_entries.amount_minor) as gross, -sum(if(ledger_entries.account = ?, ledger_entries.amount_minor, 0)) as teacher', [Account::TeacherShare->value])
            ->toBase()->get();

        return response()->json(['data' => [
            'month' => $month->setTimezone('Asia/Dhaka')->format('Y-m'),
            'rows' => $rows->map(fn (object $row): array => [
                'id' => $row->id, 'teacher' => $row->name, 'classes' => (int) $row->classes, 'students' => (int) $row->students,
                'gross_minor' => (int) $row->gross, 'teacher_minor' => (int) $row->teacher, 'ilm_minor' => (int) $row->gross - (int) $row->teacher,
            ]),
            'listing_minor' => -(int) LedgerEntry::where('account', Account::ClassIncome)->whereHas('journal', fn (Builder $journal) => $journal
                ->where('created_at', '>=', $month)->where('created_at', '<', $month->setTimezone('Asia/Dhaka')->addMonth()->utc())
                ->whereRelation('order', 'kind', OrderKind::ClassListing))->sum('amount_minor'),
        ]]);
    }

    /** Refunds of classes, with what the policy looks at. The decision is made like any other refund. */
    public function refunds(Enrolments $enrolments): JsonResponse
    {
        return response()->json(['data' => Refund::with('order.user')->whereRelation('order', 'kind', OrderKind::ClassMonth)
            ->orderByRaw("status = 'open' desc")->latest('id')->limit(100)->get()
            ->map(fn (Refund $refund): array => [
                ...$refund->only(['id', 'amount_minor', 'reason', 'note', 'answer', 'status', 'created_at']),
                'reference' => $refund->reference(),
                'order' => $refund->order->reference,
                'title' => $refund->order->title(),
                'details' => $refund->order->details(),
                'payer' => $refund->order->user->name,
                'most_minor' => $refund->order->total_minor - $refund->order->refunded_minor,
                'facts' => $enrolments->refundFacts($refund->order),
            ])]);
    }

    /** @return array<string, mixed> */
    private function row(Classroom $classroom): array
    {
        return [
            ...(new ClassroomResource($classroom))->resolve(),
            'reference' => $classroom->reference(),
            'submitted_at' => $classroom->submitted_at,
            'month_minor' => $classroom->fee_minor * $classroom->enrolments()->where('status', EnrolmentStatus::Active)->count(),
        ];
    }

    private function sum(Account $account, CarbonImmutable $from): int
    {
        return -(int) LedgerEntry::where('account', $account)->whereHas('journal', fn (Builder $journal) => $journal->where('created_at', '>=', $from))->sum('amount_minor');
    }

    private function month(?string $month): CarbonImmutable
    {
        return ($month === null ? CarbonImmutable::now('Asia/Dhaka') : CarbonImmutable::parse("{$month}-01", 'Asia/Dhaka'))->startOfMonth()->utc();
    }
}
