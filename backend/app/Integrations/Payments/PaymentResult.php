<?php

namespace App\Integrations\Payments;

/** What the gateway says about one payment. */
final readonly class PaymentResult
{
    /** @param 'paid'|'failed'|'pending' $status */
    private function __construct(
        public string $status,
        public ?string $transaction = null,
        public int $amountMinor = 0,
        public string $currency = 'BDT',
        public ?int $feeMinor = null,
        public ?string $failure = null,
    ) {}

    /** @param int|null $feeMinor Null when the gateway does not tell; then it is estimated. */
    public static function paid(string $transaction, int $amountMinor, string $currency, ?int $feeMinor = null): self
    {
        return new self('paid', $transaction, $amountMinor, $currency, $feeMinor);
    }

    public static function failed(string $why): self
    {
        return new self('failed', failure: $why);
    }

    public static function pending(): self
    {
        return new self('pending');
    }

    /** "1250.50" becomes 125050, without rounding mistakes. */
    public static function minor(string|int|float|null $amount): int
    {
        return (int) round((float) str_replace(',', '', (string) $amount) * 100);
    }

    public static function major(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }
}
