import { useLocale, useTranslations } from "next-intl";
import { Avatar } from "@/components/avatar";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card } from "@/components/ui/display";
import { BackLink, TextLink } from "@/features/auth/parts";
import { Stars } from "@/features/placements/parts";
import { formatNumber } from "@/lib/format";
import { AudienceBadge, Cover, Money, useWeekTime, useWhen, When } from "./parts";
import type { ClassRules, Classroom } from "./types";
import { ClassWaitlist } from "./waitlist";

export type PublicClassroom = Classroom & { next_lesson: string | null; rules: ClassRules };

const isAhead = (day: string) => new Date(day) > new Date();

export function ClassPage({ classroom }: { classroom: PublicClassroom }) {
  const t = useTranslations("classes");
  const locale = useLocale();
  const { weekday, hour } = useWeekTime();
  const when = useWhen();
  const { teacher, rules } = classroom;
  const left = Math.max(0, classroom.seats - classroom.taken);
  const number = (value: number) => formatNumber(value, locale);
  return (
    <div className="page-width flex flex-col gap-5 pt-8 pb-20">
      <BackLink href="/classes">← {t("page.back")}</BackLink>
      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="flex min-w-0 flex-col gap-5">
          <div className="overflow-hidden rounded-[22px] border border-line bg-surface">
            <Cover main classroom={classroom} className="min-h-44 sm:p-8" />
            <div className="flex flex-wrap gap-2 p-5">
              <AudienceBadge audience={classroom.audience} />
              {classroom.is_recorded && <Badge tone="info">{t("recorded")}</Badge>}
              <Badge tone="primary">
                {t(isAhead(classroom.starts_on) ? "starts" : "started", { day: when(classroom.starts_on, "day") })}
              </Badge>
              {classroom.chapters !== null && (
                <Badge>
                  {t("page.progress", { done: classroom.chapters_done, total: classroom.chapters })}
                </Badge>
              )}
            </div>
          </div>
          {classroom.about && (
            <Card className="flex flex-col gap-2">
              <h2 className="text-lg font-extrabold">{t("page.about")}</h2>
              <p className="leading-relaxed whitespace-pre-line">{classroom.about}</p>
            </Card>
          )}
          <Card className="flex flex-col gap-3">
            <h2 className="text-lg font-extrabold">
              {t("page.schedule")}{" "}
              <span className="text-[13px] font-semibold text-muted">({t("page.dhaka")})</span>
            </h2>
            <ul className="divide-y divide-line">
              {classroom.times.map((time) => (
                <li key={`${time.weekday}${time.starts_at}`} className="flex justify-between gap-4 py-2.5 text-sm">
                  <b>{weekday(time.weekday, "long")}</b>
                  <span>
                    {hour(time.starts_at)} · {t("page.minutes", { count: time.minutes })}
                  </span>
                </li>
              ))}
            </ul>
          </Card>
          <Card className="flex flex-wrap items-center gap-4">
            <Avatar name={teacher.name} photo={teacher.photo_url} />
            <div className="min-w-0 flex-1">
              <p className="text-[13px] font-semibold text-muted">{t("page.teacher")}</p>
              <h2 className="text-lg font-extrabold">{teacher.name}</h2>
              <p className="text-sm text-muted">{teacher.institution}</p>
              {teacher.rating !== null && <Stars rating={teacher.rating} count={teacher.review_count} />}
            </div>
            <ButtonLink href={`/tutor/${teacher.slug}`} variant="outline">
              {t("page.profile")}
            </ButtonLink>
          </Card>
        </div>
        <Card className="flex flex-col gap-4 lg:sticky lg:top-24">
          <p>
            <b className="text-[34px] leading-none font-extrabold">
              <Money minor={classroom.fee_minor} />
            </b>{" "}
            <span className="text-muted">{t("perMonth")}</span>
          </p>
          <p className="text-sm font-semibold">
            {t("page.seats", { taken: classroom.taken, seats: classroom.seats })}
          </p>
          {classroom.next_lesson && (
            <p className="text-sm">
              {t("page.nextLesson")}:{" "}
              <b>
                <When value={classroom.next_lesson} />
              </b>
            </p>
          )}
          {left > 0 && (
            <ButtonLink href={`/classes/${classroom.slug}/join`} size="lg">
              {t("join")}
            </ButtonLink>
          )}
          {rules.trial_lessons > 0 && classroom.next_lesson && (
            <ButtonLink href={`/classes/${classroom.slug}/join?trial=1`} size="lg" variant="outline">
              {t("page.trial", { count: rules.trial_lessons })}
            </ButtonLink>
          )}
          {left === 0 && <ClassWaitlist slug={classroom.slug} />}
          <ul className="flex flex-col gap-2 border-t border-line pt-4 text-[13px] text-muted">
            <li>✓ {t("page.month")}</li>
            <li>
              ✓ {t("page.refund", { days: number(rules.refund_days), lessons: number(rules.refund_lessons) })}
            </li>
          </ul>
          <TextLink href="/report" className="text-[13px]">
            {t("page.report")}
          </TextLink>
        </Card>
      </div>
    </div>
  );
}
