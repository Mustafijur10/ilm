import type { PublicPricing } from "@/lib/content";
import { formatNumber } from "@/lib/format";

/** "20–30%", from the fee table that admin set. */
export function feeRange(pricing: PublicPricing | null, locale: string): string {
  const rates = (pricing?.slabs ?? []).map(({ rate_percent }) => rate_percent);
  if (!rates.length) return "—";
  const [low, high] = [Math.min(...rates), Math.max(...rates)].map((rate) =>
    formatNumber(rate, locale),
  );
  return low === high ? `${low}%` : `${low}–${high}%`;
}
