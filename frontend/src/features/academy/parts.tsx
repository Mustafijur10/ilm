"use client";

import { useState } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Badge, type Tone } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import type { SessionStatus, Subscription, Zones } from "./types";
import { cityOf, DHAKA } from "./zones";

const SESSION: Record<SessionStatus, Tone> = {
  planned: "info",
  done: "success",
  missed: "danger",
  teacher_missed: "warning",
  cancelled: "neutral",
};

export function SessionBadge({ status }: { status: SessionStatus }) {
  const t = useTranslations("academy.session");
  return <Badge tone={SESSION[status]}>{t(status)}</Badge>;
}

const STATUS: Record<Subscription["status"], Tone> = { waiting: "warning", active: "success", ended: "neutral" };

export function SubscriptionBadge({ status }: { status: Subscription["status"] }) {
  const t = useTranslations("academy.status");
  return <Badge tone={STATUS[status]}>{t(status)}</Badge>;
}

/** A moment on the clock of one place. The city is named, so nobody mixes them up. */
export function InZone({ value, zone = DHAKA, style = "moment" }: { value: string; zone?: string; style?: "moment" | "time" }) {
  const format = useFormatter();
  return (
    <>
      {format.dateTime(new Date(value), {
        ...(style === "moment" && { weekday: "short", day: "numeric", month: "short" }),
        hour: "numeric",
        minute: "2-digit",
        timeZone: zone,
      })}{" "}
      ({cityOf(zone)})
    </>
  );
}

export type Country = { code: string; name: string };

/** The country, and the city when a country has several clocks. */
export function PlaceFields({
  countries,
  zones,
  start = { country: "AE" },
  onZone,
  error,
}: {
  countries: Country[];
  zones: Zones;
  start?: { country: string; timezone?: string };
  onZone?: (zone: string) => void;
  error?: string;
}) {
  const t = useTranslations("academy.form");
  const [country, setCountry] = useState(start.country);
  const [zone, setZone] = useState(start.timezone ?? zones[start.country][0]);
  const choose = (next: string) => {
    setZone(next);
    onZone?.(next);
  };
  return (
    <>
      <SelectField
        label={t("country")}
        name="country"
        value={country}
        error={error}
        onChange={({ target }) => {
          setCountry(target.value);
          choose(zones[target.value][0]);
        }}
      >
        {countries.map(({ code, name }) => (
          <option key={code} value={code}>
            {name}
          </option>
        ))}
      </SelectField>
      {zones[country].length > 1 ? (
        <SelectField label={t("city")} name="timezone" value={zone} onChange={({ target }) => choose(target.value)}>
          {zones[country].map((item) => (
            <option key={item} value={item}>
              {cityOf(item)}
            </option>
          ))}
        </SelectField>
      ) : (
        <input type="hidden" name="timezone" value={zone} />
      )}
    </>
  );
}
