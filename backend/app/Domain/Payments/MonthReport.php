<?php

namespace App\Domain\Payments;

use App\Domain\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Profit and loss, read straight from the ledger. */
final readonly class MonthReport
{
    public function __construct(private Settings $settings) {}

    /** The moment a month begins in Bangladesh. */
    public static function start(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Dhaka')->utc();
    }

    /** @return array{income: array<string, int>, costs: array<string, int>, revenue: int, cost: int, profit: int} */
    public function of(CarbonImmutable $from, ?CarbonImmutable $until = null): array
    {
        $sums = [];

        foreach ($this->entries($from, $until)->selectRaw('account, currency, sum(amount_minor) as amount')->groupBy('account', 'currency')->get() as $row) {
            $sums[$row->account] = ($sums[$row->account] ?? 0) + $this->inTaka((int) $row->amount, $row->currency);
        }

        $income = array_map(fn (Account $account): int => -($sums[$account->value] ?? 0), $this->keyed(Account::income()));
        $costs = array_map(fn (Account $account): int => $sums[$account->value] ?? 0, $this->keyed(Account::costs()));

        return [
            'income' => $income, 'costs' => $costs, 'revenue' => array_sum($income), 'cost' => array_sum($costs),
            'profit' => array_sum($income) - array_sum($costs),
        ];
    }

    /** @return list<array{month: string, revenue_minor: int, cost_minor: int}> The last months, oldest first. */
    public function months(int $count): array
    {
        $first = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->subMonths($count - 1);
        $income = array_column(Account::income(), 'value');
        $months = [];

        for ($i = 0; $i < $count; $i++) {
            $month = $first->addMonths($i)->format('Y-m');
            $months[$month] = ['month' => $month, 'revenue_minor' => 0, 'cost_minor' => 0];
        }

        $rows = $this->entries($first->utc(), null)
            ->selectRaw("date_format(date_add(ledger_journals.created_at, interval 6 hour), '%Y-%m') as month, account, currency, sum(amount_minor) as amount")
            ->groupBy('month', 'account', 'currency')->get();

        foreach ($rows as $row) {
            $amount = $this->inTaka((int) $row->amount, $row->currency);

            if (isset($months[$row->month])) {
                in_array($row->account, $income, true) ? $months[$row->month]['revenue_minor'] -= $amount : $months[$row->month]['cost_minor'] += $amount;
            }
        }

        return array_values($months);
    }

    /** Foreign fees at the rate of the settings. Income is always booked in taka. */
    public function inTaka(int $minor, string $currency): int
    {
        return $currency === 'BDT' ? $minor : intdiv($minor * $this->settings->get('academy.'.strtolower($currency).'_rate'), 100);
    }

    private function entries(CarbonImmutable $from, ?CarbonImmutable $until): Builder
    {
        return DB::table('ledger_entries')->join('ledger_journals', 'ledger_journals.id', '=', 'ledger_entries.journal_id')
            ->whereIn('account', array_column([...Account::income(), ...Account::costs()], 'value'))
            ->where('ledger_journals.created_at', '>=', $from)
            ->when($until !== null, fn (Builder $query) => $query->where('ledger_journals.created_at', '<', $until));
    }

    /**
     * @param  list<Account>  $accounts
     * @return array<string, Account>
     */
    private function keyed(array $accounts): array
    {
        return array_combine(array_column($accounts, 'value'), $accounts);
    }
}
