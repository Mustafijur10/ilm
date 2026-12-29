import { useFormatter, useLocale, useTranslations } from "next-intl";
import { Avatar } from "@/components/avatar";
import { ButtonLink } from "@/components/ui/button";
import { Badge, type Tone } from "@/components/ui/display";
import { Stars } from "@/features/placements/parts";
import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import type { Audience, Classroom, ClassroomStatus, EnrolmentState, Lesson, LessonState, Time } from "./types";

const STATUS: Record<ClassroomStatus, Tone> = {
  draft: "neutral",
  review: "info",
  live: "success",
  paused: "warning",
  closed: "neutral",
};
const STATE: Record<EnrolmentState, Tone> = {
  active: "success",
  due: "danger",
  trial: "info",
  pending: "warning",
  ended: "neutral",
};
const LESSON: Record<LessonState, Tone> = {
  planned: "info",
  live: "success",
  done: "neutral",
  cancelled: "danger",
};
const COVERS = [
  "from-[#0f766e] to-[#0b2826]",
  "from-[#1e4d7a] to-[#0d2036]",
  "from-[#8a5a10] to-[#3a2405]",
  "from-[#6b2f5b] to-[#2a1024]",
];

export function StatusBadge({ status }: { status: ClassroomStatus }) {
  const t = useTranslations("classes.status");
  return <Badge tone={STATUS[status]}>{t(status)}</Badge>;
}

export function StateBadge({ state }: { state: EnrolmentState }) {
  const t = useTranslations("classes.state");
  return <Badge tone={STATE[state]}>{t(state)}</Badge>;
}

export function LessonBadge({ state }: { state: LessonState }) {
  const t = useTranslations("classes.lesson");
  return <Badge tone={LESSON[state]}>{t(state)}</Badge>;
}

/** The way into the live room, and to what was recorded. */
export function RoomLinks({ lesson, enrolment }: { lesson: Lesson; enrolment?: number }) {
  const t = useTranslations("classes.lesson");
  return (
    <>
      {lesson.open && (
        <ButtonLink href={`/room/class/${lesson.id}${enrolment ? `?enrolment=${enrolment}` : ""}`} size="sm">
          {t("enter")}
        </ButtonLink>
      )}
      {lesson.recordings?.map(({ id, seconds }) => (
        <a
          key={id}
          href={`/api/v1/class-recordings/${id}`}
          target="_blank"
          rel="noreferrer"
          className="font-extrabold text-primary hover:underline"
        >
          {t("watch", { minutes: Math.max(1, Math.round((seconds ?? 0) / 60)) })}
        </a>
      ))}
    </>
  );
}

export function AudienceBadge({ audience }: { audience: Audience }) {
  const t = useTranslations("classes.audience");
  return <Badge tone={audience === "mixed" ? "neutral" : "warning"}>{t(audience)}</Badge>;
}

export function Money({ minor }: { minor: number }) {
  return formatMoney(minor, "BDT", useLocale());
}

const STYLES = {
  /** A day without a time, such as "2027-03-10". */
  day: { day: "numeric", month: "short", year: "numeric" },
  moment: { weekday: "short", day: "numeric", month: "short", hour: "numeric", minute: "2-digit" },
  time: { hour: "numeric", minute: "2-digit" },
} as const;

export function useWhen() {
  const format = useFormatter();
  return (value: string, style: keyof typeof STYLES = "moment") =>
    format.dateTime(new Date(value), STYLES[style]);
}

export function When({ value, style }: { value: string; style?: keyof typeof STYLES }) {
  return useWhen()(value, style);
}

/** Names of weekdays and hours that belong to no date. */
export function useWeekTime() {
  const format = useFormatter();
  return {
    weekday: (day: number, length: "short" | "long" = "short") =>
      format.dateTime(new Date(Date.UTC(2023, 0, 1 + day)), { weekday: length, timeZone: "UTC" }),
    hour: (time: string) => {
      const [hours, minutes] = time.split(":").map(Number);
      return format.dateTime(new Date(Date.UTC(2023, 0, 1, hours, minutes)), {
        hour: "numeric",
        minute: "2-digit",
        timeZone: "UTC",
      });
    },
  };
}

/** "Sun, Tue · 7:00 PM", with days of the same hour together. */
export function Times({ times }: { times: Time[] }) {
  const { weekday, hour } = useWeekTime();
  const hours = new Map<string, number[]>();
  for (const time of times) {
    hours.set(time.starts_at, [...(hours.get(time.starts_at) ?? []), time.weekday]);
  }
  return [...hours]
    .map(([time, days]) => `${days.map((day) => weekday(day)).join(", ")} · ${hour(time)}`)
    .join("; ");
}

/** `main` is for the page of the class itself, where the title is the main heading. */
export function Cover({ classroom, className, main = false }: { classroom: Classroom; className?: string; main?: boolean }) {
  const Title = main ? "h1" : "h3";
  return (
    <div
      className={cn(
        "flex flex-col justify-between gap-6 bg-gradient-to-br p-5 text-white",
        COVERS[classroom.id % COVERS.length],
        className,
      )}
    >
      <p className="text-[13px] font-bold opacity-90">
        {[classroom.subject, classroom.class_level].filter(Boolean).join(" · ")}
      </p>
      <Title className="text-xl leading-snug font-extrabold">{classroom.title}</Title>
    </div>
  );
}

/** One class in the public list. */
export function ClassCard({ classroom }: { classroom: Classroom }) {
  const t = useTranslations("classes");
  const { teacher } = classroom;
  const left = Math.max(0, classroom.seats - classroom.taken);
  const page = `/classes/${classroom.slug}`;
  return (
    <article className="flex min-w-0 flex-col overflow-hidden rounded-[22px] border border-line bg-surface">
      <Link href={page} className="focus-visible:-outline-offset-4">
        <Cover classroom={classroom} className="min-h-36" />
      </Link>
      <div className="flex flex-1 flex-col gap-3.5 p-5">
        <div className="flex flex-wrap gap-2">
          <AudienceBadge audience={classroom.audience} />
          {classroom.is_recorded && <Badge tone="info">{t("recorded")}</Badge>}
          <Badge tone={left ? "primary" : "danger"}>
            {left ? t("seatsLeft", { count: left }) : t("full")}
          </Badge>
        </div>
        <p className="text-sm font-semibold">
          <Times times={classroom.times} />
        </p>
        <div className="flex items-center gap-3">
          <Avatar name={teacher.name} photo={teacher.photo_url} className="size-11 text-sm" />
          <div className="min-w-0">
            <p className="truncate text-sm font-bold">{teacher.name}</p>
            <p className="truncate text-[13px] text-muted">{teacher.institution}</p>
          </div>
          {teacher.rating !== null && (
            <span className="ml-auto">
              <Stars rating={teacher.rating} count={teacher.review_count} />
            </span>
          )}
        </div>
        <div className="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3.5">
          <p>
            <b className="text-xl font-extrabold">
              <Money minor={classroom.fee_minor} />
            </b>{" "}
            <span className="text-[13px] text-muted">{t("perMonth")}</span>
          </p>
          <ButtonLink
            href={left ? `${page}/join` : page}
            variant={left ? "primary" : "outline"}
            aria-label={`${t(left ? "join" : "details")}: ${classroom.title}`}
          >
            {t(left ? "join" : "details")}
          </ButtonLink>
        </div>
      </div>
    </article>
  );
}
