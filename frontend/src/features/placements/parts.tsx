import { useFormatter, useLocale, useTranslations } from "next-intl";
import { Badge, type Tone } from "@/components/ui/display";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import type { FeePlacement, FeeState, Placement } from "./types";

const FEE_TONES: Record<FeeState, Tone> = {
  waiting: "info",
  due: "warning",
  overdue: "danger",
  paused: "danger",
  paid: "success",
  waived: "neutral",
};
const STATUS_TONES: Record<Placement["status"], Tone> = {
  proposed: "warning",
  active: "success",
  ended: "neutral",
  declined: "neutral",
};

/** Days are written as dates without a time zone, so they are read as UTC. */
export function useDay() {
  const format = useFormatter();
  return (day: string) => format.dateTime(new Date(day), { dateStyle: "medium", timeZone: "UTC" });
}

export function PlacementBadge({ status }: { status: Placement["status"] }) {
  const t = useTranslations("placements.status");
  return <Badge tone={STATUS_TONES[status]}>{t(status)}</Badge>;
}

export function FeeBadge({ item }: { item: FeePlacement }) {
  const t = useTranslations("placements");
  const day = useDay();
  const { state, reviewing, due_on } = item.fee;
  if (reviewing) return <Badge tone="info">{t("fee.reviewing")}</Badge>;
  return (
    <Badge tone={FEE_TONES[state]}>
      {state === "due" && due_on ? t("fee.dueOn", { day: day(due_on) }) : t(`fee.${state}`)}
    </Badge>
  );
}

export function Stars({ rating, count }: { rating: number; count?: number }) {
  const t = useTranslations("placements");
  const locale = useLocale();
  const shown = formatNumber(rating, locale, Number.isInteger(rating) ? 0 : 1);
  return (
    <span className="inline-flex items-center gap-1 text-[13px] font-extrabold">
      <span aria-hidden="true" className="text-accent">
        ★
      </span>
      <span className={cn(count === undefined && "sr-only")}>
        {count === undefined ? t("starsOf", { rating: shown }) : t("rated", { rating: shown, count })}
      </span>
      {count === undefined && <span aria-hidden="true">{shown}</span>}
    </span>
  );
}
