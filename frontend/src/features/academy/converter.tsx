"use client";

import { useState } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { SelectField } from "@/components/ui/field";
import { cn } from "@/lib/cn";
import type { Country } from "./parts";
import { cityOf, clockIn, DHAKA, momentIn } from "./zones";

const HOURS = Array.from({ length: 48 }, (_, half) => `${String(half >> 1).padStart(2, "0")}:${half % 2 ? "30" : "00"}`);
const minutesOf = (clock: string) => Number(clock.slice(11, 13)) * 60 + Number(clock.slice(14, 16));

/** Shows what a time at home is in Dhaka. `today` comes from the server, so both sides render the same. */
export function TimeConverter({ places, today }: { places: (Country & { zone: string })[]; today: string }) {
  const t = useTranslations("academy.converter");
  const format = useFormatter();
  const [zone, setZone] = useState(places[0].zone);
  const [time, setTime] = useState("18:00");
  const moment = momentIn(zone, `${clockIn(zone, today).slice(0, 10)}T${time}`)!;
  const dhaka = minutesOf(clockIn(DHAKA, moment));
  const open = dhaka >= 7 * 60 && dhaka <= 23 * 60;
  const show = (value: Date, timeZone: string) =>
    format.dateTime(value, { hour: "numeric", minute: "2-digit", timeZone });
  return (
    <section
      aria-labelledby="converter"
      className="flex min-w-0 flex-col gap-5 rounded-3xl border border-white/15 bg-white/5 p-6 sm:p-7"
    >
      <h2 id="converter" className="text-xl font-extrabold">
        {t("title")}
      </h2>
      <div className="flex flex-wrap gap-2">
        {places.map((place) => (
          <button
            key={place.zone}
            type="button"
            aria-pressed={place.zone === zone}
            onClick={() => setZone(place.zone)}
            className={cn(
              "min-h-11 rounded-full border border-white/20 px-4 text-sm font-bold",
              place.zone === zone ? "bg-brand-amber text-brand-dark" : "bg-brand-dark text-[#d4e2df]",
            )}
          >
            {place.name}
          </button>
        ))}
      </div>
      <SelectField label={t("choose")} value={time} onChange={({ target }) => setTime(target.value)} className="text-ink">
        {HOURS.map((item) => (
          <option key={item} value={item}>
            {format.dateTime(new Date(`2023-01-01T${item}:00Z`), { hour: "numeric", minute: "2-digit", timeZone: "UTC" })}
          </option>
        ))}
      </SelectField>
      <div aria-live="polite" className="flex flex-col gap-4">
        <dl className="grid grid-cols-2 gap-3">
          {(
            [
              [t("yours", { city: cityOf(zone) }), zone],
              [t("dhaka"), DHAKA],
            ] as const
          ).map(([label, place]) => (
            <div key={label} className="rounded-2xl bg-brand-dark p-4">
              <dt className="text-[13px] font-semibold text-[#c8dad6]">{label}</dt>
              <dd className="mt-1 text-2xl font-extrabold sm:text-3xl">{show(moment, place)}</dd>
            </div>
          ))}
        </dl>
        <p className="text-sm leading-relaxed text-[#c8dad6]">{t(open ? "open" : "closed")}</p>
      </div>
    </section>
  );
}
