import { useTranslations } from "next-intl";
import { Badge, type Tone } from "@/components/ui/display";
import type { Booking, BookingStatus, ConsultantStatus } from "./types";

const BOOKING: Record<BookingStatus, Tone> = {
  held: "warning",
  confirmed: "info",
  completed: "success",
  no_show: "danger",
  expert_missed: "danger",
  cancelled: "neutral",
};
const EXPERT: Record<ConsultantStatus, Tone> = {
  draft: "neutral",
  review: "info",
  returned: "warning",
  verified: "success",
  paused: "danger",
};

export function BookingBadge({ status }: { status: BookingStatus }) {
  const t = useTranslations("consult.status");
  return <Badge tone={BOOKING[status]}>{t(status)}</Badge>;
}

export function ExpertBadge({ status }: { status: ConsultantStatus }) {
  const t = useTranslations("consult.expertStatus");
  return <Badge tone={EXPERT[status]}>{t(status)}</Badge>;
}

/** "Video · 45 min · Full session". */
export function About({ booking }: { booking: Pick<Booking, "kind" | "mode" | "minutes"> }) {
  const t = useTranslations("consult");
  return [t(`modes.${booking.mode}`), t("minutes", { count: booking.minutes }), t(`kinds.${booking.kind}`)].join(" · ");
}
