import { useFormatter, useLocale, useTranslations } from "next-intl";
import { Badge, type Tone } from "@/components/ui/display";
import { dateOn, WEEK } from "@/features/tutors/week";
import { formatMoney } from "@/lib/format";
import type { Requirement, RequirementStatus } from "./types";

const TONES: Record<RequirementStatus, Tone> = {
  waitlisted: "warning",
  open: "info",
  shortlisted: "info",
  demo: "primary",
  started: "success",
  closed: "neutral",
};

export function StatusBadge({ status }: { status: RequirementStatus }) {
  const t = useTranslations("requirement.status");
  return <Badge tone={TONES[status]}>{t(status)}</Badge>;
}

/** "Sat, Mon, Wed · Evening" */
export function useSchedule() {
  const format = useFormatter();
  const slots = useTranslations("profile.slots");
  return ({ days, slot }: Pick<Requirement, "days" | "slot">) => {
    const names = WEEK.filter((day) => days.includes(day)).map((day) =>
      format.dateTime(dateOn(day), { weekday: "short", timeZone: "UTC" }),
    );
    return `${names.join(", ")} · ${slots(slot)}`;
  };
}

export function useShortFacts() {
  const t = useTranslations("requirement");
  const schedule = useSchedule();
  return (item: Requirement) =>
    [
      item.area ?? t("modes.online"),
      item.curriculum,
      t(`students.${item.student_gender}`),
      item.tutor_gender && `${t("tutorGender")}: ${t(`genders.${item.tutor_gender}`)}`,
      schedule(item),
    ]
      .filter(Boolean)
      .join(" · ");
}

export function RequirementFacts({ item }: { item: Requirement }) {
  const t = useTranslations("requirement");
  const format = useFormatter();
  const locale = useLocale();
  const schedule = useSchedule();
  const facts = [
    [t("subjects"), item.subjects.join(", ")],
    [t("class"), item.class],
    [t("curriculum"), item.curriculum],
    [t("student"), t(`students.${item.student_gender}`)],
    [t("area"), item.area ?? t("modes.online")],
    [t("nearby"), item.landmark],
    [t("when"), schedule(item)],
    [t("tutorGender"), t(`genders.${item.tutor_gender ?? "any"}`)],
    [t("salaryShort"), formatMoney(item.salary_minor, "BDT", locale)],
    [
      t("start"),
      item.start_date
        ? format.dateTime(new Date(item.start_date), { dateStyle: "medium", timeZone: "UTC" })
        : t("soon"),
    ],
    [t("noteShort"), item.note],
  ];
  return (
    <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
      {facts.map(
        ([name, value]) =>
          value && (
            <div key={name} className="min-w-0">
              <dt className="text-[13px] text-muted">{name}</dt>
              <dd className="font-bold break-words">{value}</dd>
            </div>
          ),
      )}
    </dl>
  );
}
