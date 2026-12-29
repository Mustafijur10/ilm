"use client";

import { useState } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Chip } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";

const dayOf = (slot: string) => new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" }).format(new Date(slot));

/** First a day, then a free time on that day. */
export function SlotPicker({
  slots,
  value,
  onChange,
  error,
}: {
  slots: string[];
  value: string;
  onChange: (slot: string) => void;
  error?: string;
}) {
  const t = useTranslations("consult.panel");
  const format = useFormatter();
  const days = [...new Set(slots.map(dayOf))];
  const [picked, setPicked] = useState("");
  const day = days.includes(picked) ? picked : days[0];
  if (!day) return <Notice tone="info">{t("noSlots")}</Notice>;
  return (
    <>
      <fieldset>
        <legend className="mb-2 text-sm font-bold">{t("date")}</legend>
        <div className="flex flex-wrap gap-2">
          {days.map((item) => (
            <Chip
              key={item}
              type="radio"
              name="day"
              checked={item === day}
              onChange={() => {
                setPicked(item);
                onChange("");
              }}
              label={format.dateTime(new Date(`${item}T00:00:00Z`), {
                weekday: "short",
                day: "numeric",
                month: "short",
                timeZone: "UTC",
              })}
            />
          ))}
        </div>
      </fieldset>
      <fieldset>
        <legend className="mb-2 text-sm font-bold">
          {t("time")} <span className="font-normal text-muted">{t("dhaka")}</span>
        </legend>
        <div className="flex flex-wrap gap-2">
          {slots
            .filter((slot) => dayOf(slot) === day)
            .map((slot) => (
              <Chip
                key={slot}
                type="radio"
                name="slot"
                checked={slot === value}
                onChange={() => onChange(slot)}
                label={format.dateTime(new Date(slot), { hour: "numeric", minute: "2-digit" })}
              />
            ))}
        </div>
        {error && (
          <p role="alert" className="mt-1.5 text-[13px] font-semibold text-danger">
            {error}
          </p>
        )}
      </fieldset>
    </>
  );
}
