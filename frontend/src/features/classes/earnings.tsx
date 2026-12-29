"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { formatMoney, formatNumber } from "@/lib/format";

/** What a full class brings, for teachers who are thinking about it. */
export function EarningsPreview({ percent }: { percent: number }) {
  const t = useTranslations("classes.open");
  const locale = useLocale();
  const [students, setStudents] = useState(25);
  const [fee, setFee] = useState(1000);
  return (
    <div className="flex flex-col gap-5 rounded-[24px] border border-line bg-surface p-6 text-ink sm:p-8">
      <h2 className="text-xl font-extrabold">{t("calculator")}</h2>
      <label className="flex flex-col gap-2 text-sm font-bold">
        <span className="flex justify-between">
          {t("students")} <span>{formatNumber(students, locale)}</span>
        </span>
        <input
          type="range"
          min={5}
          max={100}
          step={5}
          value={students}
          onChange={(event) => setStudents(Number(event.target.value))}
          className="h-8 accent-primary"
        />
      </label>
      <label className="flex flex-col gap-2 text-sm font-bold">
        <span className="flex justify-between">
          {t("fee")} <span>{formatMoney(fee * 100, "BDT", locale)}</span>
        </span>
        <input
          type="range"
          min={300}
          max={5000}
          step={100}
          value={fee}
          onChange={(event) => setFee(Number(event.target.value))}
          className="h-8 accent-primary"
        />
      </label>
      <p aria-live="polite" className="rounded-2xl bg-primary-soft p-5 text-primary-ink">
        <span className="block text-sm font-bold">{t("result")}</span>
        <b className="text-[34px] leading-tight font-extrabold">
          {formatMoney(Math.floor(students * fee * percent), "BDT", locale)}
        </b>
      </p>
    </div>
  );
}
