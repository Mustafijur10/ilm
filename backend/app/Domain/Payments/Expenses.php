<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Enums\ExpenseCategory;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Placement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What ILM pays for itself: salaries, adverts, servers. */
final readonly class Expenses
{
    public function __construct(private Ledger $ledger) {}

    /** Older months are closed: their numbers were already reported. */
    public static function earliestDay(): CarbonImmutable
    {
        return Placement::today()->startOfMonth()->subMonth();
    }

    /** @param array{day: string, category: string, channel?: string|null, note: string, amount_minor: int, method: string} $data */
    public function add(array $data): Expense
    {
        return DB::transaction(function () use ($data): Expense {
            $expense = Expense::create([...$data, 'created_by' => auth()->id()]);
            $this->post($expense, 1);
            AuditLog::record('expense.added', $expense, ['amount' => $expense->amount_minor]);

            return $expense;
        });
    }

    public function void(Expense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);

            if ($expense->voided_at !== null || $expense->day->lt(self::earliestDay())) {
                throw new ApiException('expense_closed', 409);
            }

            $expense->update(['voided_at' => now()]);
            $this->post($expense, -1);
            AuditLog::record('expense.voided', $expense);
        });
    }

    /** A voided expense is booked back on its own day, so that month is right again. */
    private function post(Expense $expense, int $sign): void
    {
        /** @var ExpenseCategory $category */
        $category = $expense->category;
        /** @var PaymentMethod $method */
        $method = $expense->method;
        $noon = $expense->day->shiftTimezone('Asia/Dhaka')->setTime(12, 0)->utc();
        $this->ledger->post($sign === 1 ? 'expense' : 'expense_void', "expense:{$expense->id}".($sign === 1 ? '' : ':void'), 'BDT', [
            [$category->account(), $sign * $expense->amount_minor, null],
            [Account::of($method), -$sign * $expense->amount_minor, null],
        ], at: $noon->min(now()));
    }
}
