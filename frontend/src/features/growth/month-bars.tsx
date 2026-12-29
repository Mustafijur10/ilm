"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";

/**
 * The names are made on the server: browsers and Node spell some Bangla months
 * in different ways, and React repairs such a difference with an error.
 */
export type Month = { month: string; short: string; long: string; revenue_minor: number; cost_minor: number };

const SERIES = [
  { key: "revenue_minor", name: "revenue", color: "bg-chart-1" },
  { key: "cost_minor", name: "cost", color: "bg-chart-2" },
] as const;

/** The top of the axis: 1, 2 or 5 with zeros, so the lines have round numbers. */
function roundUp(value: number) {
  const power = 10 ** Math.floor(Math.log10(Math.max(value, 100)));
  return ([1, 2, 5, 10].find((step) => step * power >= value) ?? 10) * power;
}

/** Two columns for every month. The numbers are also in a table below. */
export function MonthBars({ months }: { months: Month[] }) {
  const t = useTranslations("finance");
  const locale = useLocale();
  const [shown, setShown] = useState<string>();
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const top = roundUp(Math.max(...months.flatMap((row) => [row.revenue_minor, row.cost_minor])));

  return (
    <figure className="flex flex-col gap-3">
      <figcaption className="flex flex-wrap gap-4 text-[13px]">
        {SERIES.map((series) => (
          <span key={series.key} className="flex items-center gap-1.5">
            <span aria-hidden="true" className={cn("size-2.5 rounded-[3px]", series.color)} />
            {t(series.name)}
          </span>
        ))}
      </figcaption>
      <div className="flex gap-2">
        <div
          aria-hidden="true"
          className="flex h-52 flex-none flex-col justify-between text-right text-[11px] leading-none text-muted"
        >
          {[1, 0.5, 0].map((part) => (
            <span key={part}>{money(top * part)}</span>
          ))}
        </div>
        <div className="relative min-w-0 flex-1">
          <div aria-hidden="true" className="absolute inset-x-0 top-0 flex h-52 flex-col justify-between">
            {[1, 0.5, 0].map((part) => (
              <span key={part} className="border-t border-line" />
            ))}
          </div>
          <ol className="relative flex">
            {months.map((row, index) => (
              <li key={row.month} className="min-w-0 flex-1">
                <button
                  type="button"
                  aria-label={`${row.long}: ${t("revenue")} ${money(row.revenue_minor)}, ${t("cost")} ${money(row.cost_minor)}`}
                  onPointerEnter={() => setShown(row.month)}
                  onPointerLeave={() => setShown(undefined)}
                  onFocus={() => setShown(row.month)}
                  onBlur={() => setShown(undefined)}
                  className="flex w-full flex-col rounded-md hover:bg-surface-2/70"
                >
                  <span className="flex h-52 w-full items-end justify-center gap-0.5">
                    {SERIES.map((series) => (
                      <span
                        key={series.key}
                        className={cn("w-[34%] max-w-4 rounded-t-[4px]", series.color)}
                        style={{ height: `${(100 * Math.max(0, row[series.key])) / top}%` }}
                      />
                    ))}
                  </span>
                  {/* Every second name on phones, where twelve do not fit. */}
                  <span
                    className={cn(
                      "w-full pt-1.5 text-center text-[11px] whitespace-nowrap text-muted",
                      index % 2 === 0 && "max-xs:invisible",
                    )}
                  >
                    {row.short}
                  </span>
                </button>
                {shown === row.month && (
                  <div
                    aria-hidden="true"
                    className={cn(
                      "pointer-events-none absolute top-2 z-10 rounded-xl border border-line bg-surface p-3 text-[13px] whitespace-nowrap shadow-lg",
                      index < months.length / 2 ? "right-0" : "left-0",
                    )}
                  >
                    <b>{row.long}</b>
                    {SERIES.map((series) => (
                      <p key={series.key} className="mt-1 flex items-center gap-2">
                        <span className={cn("size-2.5 rounded-[3px]", series.color)} />
                        <span className="flex-1 text-muted">{t(series.name)}</span>
                        <b>{money(row[series.key])}</b>
                      </p>
                    ))}
                  </div>
                )}
              </li>
            ))}
          </ol>
        </div>
      </div>
      <details className="text-[13px]">
        <summary className="w-fit font-bold text-primary-ink">{t("asTable")}</summary>
        <table className="mt-2 w-full text-left">
          <thead className="text-muted">
            <tr>
              <th scope="col">{t("month")}</th>
              <th scope="col">{t("revenue")}</th>
              <th scope="col">{t("cost")}</th>
            </tr>
          </thead>
          <tbody>
            {months.toReversed().map((row) => (
              <tr key={row.month} className="border-t border-line">
                <th scope="row" className="py-1.5 font-normal">
                  {row.long}
                </th>
                <td>{money(row.revenue_minor)}</td>
                <td>{money(row.cost_minor)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </figure>
  );
}
