<?php

namespace App\Domain\Payments;

use App\Models\LedgerEntry;
use App\Models\LedgerJournal;
use App\Models\Order;
use Carbon\CarbonImmutable;
use LogicException;

/** Double-entry bookkeeping: money never appears or disappears, it only moves. */
final class Ledger
{
    /**
     * @param  string  $source  Unique name of the event, such as "payment:12".
     * @param  list<array{Account, int, int|null}>  $entries  Account, amount (debit +, credit −), owner.
     * @param  CarbonImmutable|null  $at  When it happened, for things that are written down later.
     */
    public function post(string $kind, string $source, string $currency, array $entries, ?Order $order = null, ?CarbonImmutable $at = null): void
    {
        $entries = array_values(array_filter($entries, fn (array $entry): bool => $entry[1] !== 0));

        if (array_sum(array_column($entries, 1)) !== 0) {
            throw new LogicException("Ledger entries for {$source} do not balance.");
        }

        if ($entries === []) {
            return;
        }

        $journal = new LedgerJournal(['kind' => $kind, 'source' => $source, 'order_id' => $order?->id]);
        $journal->forceFill($at === null ? [] : ['created_at' => $at])->save();
        $journal->entries()->createMany(array_map(fn (array $entry): array => [
            'account' => $entry[0], 'amount_minor' => $entry[1], 'user_id' => $entry[2] ?? null, 'currency' => $currency,
        ], $entries));
    }

    /** What an account holds: positive for money, costs; negative for income and debts. */
    public function balance(Account $account, string $currency = 'BDT', ?int $userId = null): int
    {
        return (int) LedgerEntry::where('account', $account)->where('currency', $currency)
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))->sum('amount_minor');
    }
}
