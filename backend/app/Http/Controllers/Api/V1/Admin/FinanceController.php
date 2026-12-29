<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Channel;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\ExpenseCategory;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Expenses;
use App\Domain\Payments\MonthReport;
use App\Domain\Payments\Payouts;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Http\Csv;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\LedgerEntry;
use App\Models\LedgerJournal;
use App\Models\Payment;
use App\Models\Placement;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What came in, what went out and what is left. */
class FinanceController extends Controller
{
    /** Kinds of bookings in which money moved. */
    private const array MOVES = ['payment' => ['payment'], 'refund' => ['refund'], 'payout' => ['payout'], 'expense' => ['expense', 'expense_void']];

    public function index(Request $request, MonthReport $report, Payouts $payouts, Settings $settings): JsonResponse
    {
        $month = $this->month($request);
        $from = MonthReport::start($month);
        $until = $this->next($from);
        $now = $report->of($from, $until);
        $late = Placement::where('fee_status', FeeStatus::Due);
        $day = CarbonImmutable::parse("{$month}-01");
        $paid = (int) Placement::where('fee_status', FeeStatus::Paid)->whereBetween('settled_on', [$day, $day->endOfMonth()->startOfDay()])->sum('fee_minor');
        $overdue = (int) $late->clone()->where('due_on', '<', Placement::today())->sum('fee_minor');
        $collected = Payment::where('status', PaymentStatus::Paid)->where('paid_at', '>=', $from)->where('paid_at', '<', $until)
            ->selectRaw('method, currency, sum(amount_minor) as amount')->groupBy('method', 'currency')->toBase()->get();
        $refunds = Refund::with('payment')->where('status', RefundStatus::Sent)->whereIn('id', LedgerJournal::where('kind', 'refund')
            ->where('created_at', '>=', $from)->where('created_at', '<', $until)->selectRaw("cast(substring_index(source, ':', -1) as unsigned)"))->get();
        $first = LedgerJournal::min('created_at');

        return response()->json(['data' => [
            'month' => $month,
            'first_month' => CarbonImmutable::parse($first ?? now(), 'UTC')->setTimezone('Asia/Dhaka')->format('Y-m'),
            ...$now,
            'before' => collect($report->of($this->before($from), $from))->only(['revenue', 'cost', 'profit']),
            'receivable' => [
                'count' => $late->clone()->distinct()->count('tutor_profile_id'), 'amount_minor' => (int) $late->sum('fee_minor'),
                'collection_percent' => $paid + $overdue === 0 ? null : (int) round(100 * $paid / ($paid + $overdue)),
            ],
            'refunds' => ['count' => $refunds->count(), 'amount_minor' => $refunds->sum(fn (Refund $refund): int => $report->inTaka($refund->amount_minor, $refund->payment->currency))],
            'collected' => collect(PaymentMethod::cases())->map(fn (PaymentMethod $method): array => [
                'method' => $method,
                'amount_minor' => $collected->where('method', $method->value)->sum(fn (object $row): int => $report->inTaka((int) $row->amount, $row->currency)),
            ])->filter(fn (array $row): bool => $row['amount_minor'] > 0)->sortByDesc('amount_minor')->values(),
            'payouts' => [...$this->owed($payouts), 'day' => $settings->get('classes.payout_day')],
        ]]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $page = $this->moves($request)->latest('created_at')->latest('id')->paginate(25);

        return response()->json([
            'data' => $this->rows($page->getCollection()->all()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        AuditLog::record('finance.exported', null, ['month' => $month]);
        $moves = $this->moves($request)->orderBy('created_at')->orderBy('id');

        return Csv::download("ilm-finance-{$month}.csv", ['Time (Dhaka)', 'Reference', 'From / to', 'Type', 'Channel', 'Amount', 'Currency'], (function () use ($moves) {
            foreach ($moves->lazy(300)->chunk(300) as $journals) {
                foreach ($this->rows($journals->all()) as $row) {
                    yield [
                        CarbonImmutable::parse($row['at'])->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'), $row['reference'], $row['who'],
                        $row['type'].($row['detail'] === null ? '' : ": {$row['detail']}"), $row['method'], Csv::money($row['amount_minor']), $row['currency'],
                    ];
                }
            }
        })());
    }

    public function expenses(Request $request): JsonResponse
    {
        $day = CarbonImmutable::parse($this->month($request).'-01');

        return response()->json([
            'data' => Expense::whereBetween('day', [$day, $day->endOfMonth()->startOfDay()])->latest('day')->latest('id')->get()->map(fn (Expense $expense): array => [
                ...$expense->only(['id', 'category', 'channel', 'note', 'amount_minor', 'method']), 'reference' => $expense->reference(),
                'day' => $expense->day->toDateString(), 'voided' => $expense->voided_at !== null, 'may_void' => $expense->voided_at === null && $expense->day->gte(Expenses::earliestDay()),
            ]),
            'earliest_day' => Expenses::earliestDay()->toDateString(),
            'today' => Placement::today()->toDateString(),
        ]);
    }

    public function addExpense(Request $request, Expenses $expenses): JsonResponse
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Expenses::earliestDay()->toDateString(), 'before_or_equal:'.Placement::today()->toDateString()],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            // Which channel this money went to, to know what a new tuition costs.
            'channel' => ['nullable', 'required_if:category,marketing', 'prohibited_unless:category,marketing', Rule::enum(Channel::class)],
            'note' => ['required', 'string', 'min:3', 'max:200'],
            'amount_minor' => ['required', 'integer', 'between:100,10000000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ]);

        return response()->json(['data' => ['id' => $expenses->add($data)->id]], 201);
    }

    public function voidExpense(Expense $expense, Expenses $expenses): Response
    {
        $expenses->void($expense);

        return response()->noContent();
    }

    /** @return array{teachers: array{count: int, amount_minor: int}, consultants: array{count: int, amount_minor: int}} */
    private function owed(Payouts $payouts): array
    {
        $people = LedgerEntry::where('account', Account::TeacherShare)->where('currency', 'BDT')->whereNotNull('user_id')
            ->groupBy('user_id')->havingRaw('sum(amount_minor) < 0')->selectRaw('user_id, -sum(amount_minor) as owed')->toBase()->pluck('owed', 'user_id');
        $consultants = User::query()->role(Role::Consultant->value)->whereIn('id', $people->keys())->pluck('id');
        $sum = fn ($group): array => ['count' => $group->count(), 'amount_minor' => (int) $group->sum()];

        return ['teachers' => $sum($people->except($consultants)), 'consultants' => $sum($people->only($consultants))];
    }

    /** @return Builder<LedgerJournal> */
    private function moves(Request $request): Builder
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(self::MOVES))]])['type'] ?? null;
        $from = MonthReport::start($this->month($request));

        return LedgerJournal::with(['entries', 'order.user'])->whereIn('kind', $type === null ? array_merge(...array_values(self::MOVES)) : self::MOVES[$type])
            ->where('created_at', '>=', $from)->where('created_at', '<', $this->next($from));
    }

    /**
     * @param  array<int, LedgerJournal>  $journals
     * @return list<array<string, mixed>>
     */
    private function rows(array $journals): array
    {
        $id = fn (LedgerJournal $journal): int => (int) explode(':', $journal->source)[1];
        $expenses = Expense::whereIn('id', array_map($id, array_filter($journals, fn ($journal): bool => str_starts_with($journal->kind, 'expense'))))->get()->keyBy('id');
        $users = User::whereIn('id', collect($journals)->flatMap->entries->pluck('user_id')->filter())->pluck('name', 'id');
        $money = Account::money();
        $rows = [];

        foreach ($journals as $journal) {
            $moved = $journal->entries->first(fn (LedgerEntry $entry): bool => in_array($entry->account, $money, true)) ?? $journal->entries->first();
            $expense = str_starts_with($journal->kind, 'expense') ? $expenses[$id($journal)] ?? null : null;
            $payment = in_array($journal->kind, ['payment', 'refund'], true);
            $rows[] = [
                'id' => $journal->id,
                'at' => $journal->created_at,
                'type' => $journal->kind,
                'detail' => $expense?->category->value ?? ($payment ? $journal->order?->kind->value : null),
                'reference' => match (true) {
                    $expense !== null => $expense->reference(),
                    $journal->kind === 'payout' => 'PO-'.$id($journal),
                    $journal->kind === 'refund' => 'RF-'.str_pad((string) $id($journal), 4, '0', STR_PAD_LEFT),
                    default => $journal->order?->reference,
                },
                'who' => $expense?->note ?? $journal->order?->user->name ?? $users[$journal->entries->firstWhere('user_id', '!=', null)?->user_id] ?? null,
                'method' => in_array($moved->account, $money, true) ? $moved->account->value : null,
                // What the payer paid, before the fee of the gateway.
                'amount_minor' => (int) $journal->entries->filter(fn (LedgerEntry $entry): bool => in_array($entry->account, [...$money, Account::GatewayFees], true))->sum('amount_minor'),
                'currency' => $moved->currency,
            ];
        }

        return $rows;
    }

    private function month(Request $request): string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.now('Asia/Dhaka')->format('Y-m')]])['month']
            ?? now('Asia/Dhaka')->format('Y-m');
    }

    private function next(CarbonImmutable $start): CarbonImmutable
    {
        return $start->setTimezone('Asia/Dhaka')->addMonthNoOverflow()->utc();
    }

    private function before(CarbonImmutable $start): CarbonImmutable
    {
        return $start->setTimezone('Asia/Dhaka')->subMonthNoOverflow()->utc();
    }
}
