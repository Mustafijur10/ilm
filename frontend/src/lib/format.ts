/** Money is stored in the smallest unit (poisha, cents), as in the API. */
export function formatMoney(
  minorUnits: number,
  currency: "BDT" | "USD" | "GBP" | "AED" = "BDT",
  locale = "bn",
): string {
  const amount = minorUnits / 100;
  const whole = Number.isInteger(amount);

  if (currency === "BDT") {
    const digits = formatNumber(Math.abs(amount), locale, whole ? 0 : 2);
    return `${amount < 0 ? "− " : ""}৳${digits}`;
  }

  return new Intl.NumberFormat("en-US", { style: "currency", currency }).format(
    amount,
  );
}

/** South Asian grouping: 1,48,920. Bangla pages use Bangla digits. */
export function formatNumber(value: number, locale = "bn", decimals = 0) {
  return new Intl.NumberFormat(locale === "bn" ? "bn-BD" : "en-IN", {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  }).format(value);
}
