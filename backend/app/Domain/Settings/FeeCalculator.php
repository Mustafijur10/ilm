<?php

namespace App\Domain\Settings;

use App\Models\FeeSlab;
use RuntimeException;

/** The one-time placement fee. One rate applies to the whole salary. */
final readonly class FeeCalculator
{
    public function __construct(private Settings $settings) {}

    /** @return array{salary_minor: int, rate_percent: int, fee_minor: int, keep_minor: int, capped: bool} */
    public function quote(int $salaryMinor, bool $trusted): array
    {
        $slab = FeeSlab::query()
            ->where(fn ($query) => $query->whereNull('up_to_minor')->orWhere('up_to_minor', '>=', $salaryMinor))
            ->orderByRaw('up_to_minor is null')
            ->orderBy('up_to_minor')
            ->first() ?? throw new RuntimeException('No fee slabs are set up.');

        $discount = $trusted ? $this->settings->get('fees.trusted_discount_points') : 0;
        $rate = max(0, $slab->rate_percent - $discount);
        $fee = intdiv($salaryMinor * $rate + 50, 100);
        $capped = $slab->cap_minor !== null && $fee > $slab->cap_minor;
        $fee = $capped ? $slab->cap_minor : $fee;

        return [
            'salary_minor' => $salaryMinor,
            'rate_percent' => $rate,
            'fee_minor' => $fee,
            'keep_minor' => $salaryMinor - $fee,
            'capped' => $capped,
        ];
    }
}
