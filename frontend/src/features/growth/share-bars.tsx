import { useLocale } from "next-intl";
import { formatMoney, formatNumber } from "@/lib/format";

/** Amounts next to each other, the largest first, with their part of the whole. */
export function ShareBars({ rows }: { rows: { key: string; label: string; minor: number }[] }) {
  const locale = useLocale();
  const shown = rows.filter(({ minor }) => minor > 0).toSorted((a, b) => b.minor - a.minor);
  const total = shown.reduce((sum, { minor }) => sum + minor, 0);
  return (
    <ul className="flex flex-col gap-3.5 text-sm">
      {shown.map(({ key, label, minor }) => (
        <li key={key}>
          <p className="flex justify-between gap-3">
            <span>{label}</span>
            <span className="whitespace-nowrap">
              <b>{formatMoney(minor, "BDT", locale)}</b>{" "}
              <span className="text-muted">· {formatNumber(Math.round((100 * minor) / total), locale)}%</span>
            </span>
          </p>
          <span
            aria-hidden="true"
            className="mt-1.5 block h-2.5 min-w-1 rounded-r-[4px] bg-chart-1"
            style={{ width: `${(100 * minor) / shown[0].minor}%` }}
          />
        </li>
      ))}
    </ul>
  );
}
