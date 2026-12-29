"use client";

import { useEffect, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { apiGet } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";

export type Quote = { rate_percent: number; fee_minor: number; keep_minor: number };

const SALARIES = [3000, 5000, 6000, 8000, 10000, 15000, 25000];
export const FIRST_SALARY = 6000;

/** The API calculates, so the answer always follows the fees set by admin. */
export function FeeCalculator({ first }: { first: Quote }) {
  const t = useTranslations("pricingPage.calculator");
  const locale = useLocale();
  const [salary, setSalary] = useState(FIRST_SALARY);
  const [trusted, setTrusted] = useState(false);
  const [quote, setQuote] = useState<Quote | null>(first);
  const money = (minor: number) => formatMoney(minor, "BDT", locale);

  useEffect(() => {
    if (salary === FIRST_SALARY && !trusted) return;
    const request = new AbortController();
    apiGet<{ data: Quote }>(
      `/pricing/quote?salary_minor=${salary * 100}&trusted=${trusted ? 1 : 0}`,
      request.signal,
    ).then((answer) => {
      if (!request.signal.aborted) setQuote(answer?.data ?? null);
    });
    return () => request.abort();
  }, [salary, trusted]);

  function change(nextSalary: number, nextTrusted: boolean) {
    setSalary(nextSalary);
    setTrusted(nextTrusted);
    if (nextSalary === FIRST_SALARY && !nextTrusted) setQuote(first);
  }

  const cell = "rounded-2xl p-[18px]";
  return (
    <section
      aria-label={t("title")}
      className="grid gap-6 rounded-[22px] bg-brand-dark p-6 text-white lg:grid-cols-2"
    >
      <div className="flex flex-col gap-3.5">
        <h3 className="text-lg font-extrabold">{t("title")}</h3>
        <fieldset>
          <legend className="mb-2.5 text-[13px] text-[#a7bdb8]">{t("choose")}</legend>
          <div className="flex flex-wrap gap-1.5">
            {SALARIES.map((value) => (
              <button
                key={value}
                type="button"
                aria-pressed={value === salary}
                onClick={() => change(value, trusted)}
                className={cn(
                  "min-h-10 rounded-[10px] px-3 text-[13px] font-bold",
                  value === salary ? "bg-brand-amber text-brand-dark" : "bg-[#123a37]",
                )}
              >
                {money(value * 100)}
              </button>
            ))}
          </div>
        </fieldset>
        <label className="flex min-h-11 items-center gap-2.5 text-sm text-[#d4e2df]">
          <input
            type="checkbox"
            className="size-5 accent-brand-amber"
            checked={trusted}
            onChange={(event) => change(salary, event.target.checked)}
          />
          {t("trusted")}
        </label>
      </div>
      <dl aria-live="polite" className="grid content-center gap-3 sm:grid-cols-3">
        <div className={cn(cell, "bg-[#123a37]")}>
          <dt className="text-xs font-bold text-brand-mint">{t("rate")}</dt>
          <dd className="mt-1 text-2xl font-extrabold">
            {quote ? `${formatNumber(quote.rate_percent, locale)}%` : "—"}
          </dd>
        </div>
        <div className={cn(cell, "bg-brand-amber text-brand-dark")}>
          <dt className="text-xs font-extrabold">{t("fee")}</dt>
          <dd className="mt-1 text-2xl font-extrabold">{quote ? money(quote.fee_minor) : "—"}</dd>
        </div>
        <div className={cn(cell, "bg-[#123a37]")}>
          <dt className="text-xs font-bold text-brand-mint">{t("keep")}</dt>
          <dd className="mt-1 text-2xl font-extrabold">{quote ? money(quote.keep_minor) : "—"}</dd>
        </div>
      </dl>
      <p className="text-[13px] text-[#a7bdb8] lg:col-span-2">
        {t("after", { amount: money(salary * 100) })}
      </p>
    </section>
  );
}
