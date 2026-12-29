import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, EmptyState, StatCard } from "@/components/ui/display";
import { Times } from "@/features/classes/parts";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { CancelSession, PayPlan, StopPlan } from "./family-actions";
import { InZone, SessionBadge, SubscriptionBadge } from "./parts";
import type { SessionStatus, Subscription } from "./types";
import { cityOf } from "./zones";

type Session = { id: number; starts_at: string; minutes: number; status: SessionStatus; note: string | null };
type Report = { id: number; month: string; rating: number; progress: string; next_goals: string | null; teacher: string };
type Student = Subscription & {
  paid_until: string | null;
  order: string | null;
  may_renew: boolean;
  attendance_percent: number | null;
  next: Session[];
  past: Session[];
  reports: Report[];
};
type Trial = {
  id: number;
  status: "new" | "scheduled";
  starts_at: string | null;
  timezone: string;
  meeting_link: string | null;
  course: string;
  teacher: string | null;
};
type Data = { notice_hours: number; trials: Trial[]; students: Student[] };

const load = async () => (await apiAsVisitor<{ data: Data }>("/family/academy"))?.data;
const HOUR = 3_600_000;
/** Is there still time to cancel? */
const early = (session: Session, hours: number) => Date.parse(session.starts_at) - Date.now() > hours * HOUR;

/** What to pay now: the first month, or the next one. */
async function Due({ student }: { student: Student }) {
  const [t, locale] = await Promise.all([getTranslations("family"), getLocale()]);
  if (student.status === "ended" || !(student.order || student.may_renew)) return null;
  const amount = formatMoney(student.price_minor, student.currency, locale);
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-[18px] bg-accent-soft p-5 text-accent-ink">
      <p className="text-sm font-bold">{t(student.status === "waiting" ? "first" : "nextMonth", { student: student.student_name, amount })}</p>
      <PayPlan id={student.id} label={t("pay", { amount })} name={t("payOf", { amount, student: student.student_name })} />
    </div>
  );
}

function Join({ href, label }: { href: string; label: string }) {
  return (
    <a href={href} target="_blank" rel="noreferrer" className="font-extrabold text-primary hover:underline">
      {label}
    </a>
  );
}

function Empty({ title, text, label }: Record<"title" | "text" | "label", string>) {
  return <EmptyState title={title} text={text} action={<ButtonLink href="/academy#trial">{label}</ButtonLink>} />;
}

export async function FamilyOverview() {
  const [t, format, locale, data] = await Promise.all([getTranslations("family"), getFormatter(), getLocale(), load()]);
  if (!data) return null;
  const number = (value: number) => formatNumber(value, locale);
  const students = data.students.filter(({ status }) => status !== "ended");
  return (
    <>
      {data.trials.map((trial) => (
        <Card key={trial.id} className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="font-extrabold">{t("trial", { course: trial.course })}</h2>
            <p className="text-sm text-muted">
              {trial.starts_at ? (
                <>
                  <InZone value={trial.starts_at} zone={trial.timezone} /> · {trial.teacher}
                </>
              ) : (
                t("trialWaits")
              )}
            </p>
          </div>
          {trial.meeting_link && <Join href={trial.meeting_link} label={t("join")} />}
        </Card>
      ))}
      {!data.students.length && !data.trials.length && <Empty title={t("empty")} text={t("emptyText")} label={t("book")} />}
      {students.map((student) => (
        <section key={student.id} aria-labelledby={`student-${student.id}`} className="flex min-w-0 flex-col gap-4">
          <Due student={student} />
          <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <Card className="flex flex-col gap-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id={`student-${student.id}`} className="text-lg font-extrabold">
                  {student.student_name}
                </h2>
                <SubscriptionBadge status={student.status} />
              </div>
              <dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-sm">
                {(
                  [
                    [t("course"), student.course],
                    [t("teacher"), student.teacher.name],
                    [t("times", { city: cityOf(student.timezone) }), <Times key="t" times={student.times} />],
                  ] as [string, ReactNode][]
                ).map(([label, value]) => (
                  <div key={label} className="contents">
                    <dt className="text-muted">{label}</dt>
                    <dd className="font-bold">{value}</dd>
                  </div>
                ))}
              </dl>
              <div className="grid grid-cols-2 gap-3">
                <StatCard label={t("left")} value={number(student.left)} />
                <StatCard
                  label={t("attendance")}
                  value={student.attendance_percent === null ? "—" : `${number(student.attendance_percent)}%`}
                />
              </div>
              <ButtonLink href="/family/plan" variant="outline">
                {t("seePlan")}
              </ButtonLink>
            </Card>
            <Card>
              <h3 className="text-[17px] font-extrabold">{t("next")}</h3>
              <p className="text-[13px] text-muted">{t("clock", { city: cityOf(student.timezone) })}</p>
              {student.next.length ? (
                <ul className="divide-y divide-line">
                  {student.next.map((session, index) => {
                    const time = format.dateTime(new Date(session.starts_at), {
                      weekday: "short",
                      day: "numeric",
                      month: "short",
                      hour: "numeric",
                      minute: "2-digit",
                      timeZone: student.timezone,
                    });
                    return (
                      <li key={session.id} className="flex min-h-14 flex-wrap items-center gap-3 py-2.5 text-sm">
                        <b className="min-w-0 flex-1">
                          {time}
                          <span className="block text-[13px] font-normal text-muted">
                            <InZone value={session.starts_at} style="time" />
                          </span>
                        </b>
                        {index === 0 && <Join href={student.meeting_link} label={t("join")} />}
                        {early(session, data.notice_hours) && <CancelSession id={session.id} time={time} hours={data.notice_hours} />}
                      </li>
                    );
                  })}
                </ul>
              ) : (
                <p className="py-3 text-sm text-muted">{t(student.status === "waiting" ? "afterPaying" : "none")}</p>
              )}
              {student.past.length > 0 && (
                <>
                  <h3 className="mt-4 text-[17px] font-extrabold">{t("past")}</h3>
                  <ul className="divide-y divide-line">
                    {student.past.map((session) => (
                      <li key={session.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                        <span className="min-w-0 flex-1">
                          <InZone value={session.starts_at} zone={student.timezone} />
                          {session.note && <span className="block text-muted">{session.note}</span>}
                        </span>
                        <SessionBadge status={session.status} />
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </Card>
          </div>
        </section>
      ))}
      {data.students.length > 0 && !students.length && <Empty title={t("over")} text={t("overText")} label={t("book")} />}
    </>
  );
}

export async function FamilyPlan() {
  const [t, format, locale, data] = await Promise.all([getTranslations("family"), getFormatter(), getLocale(), load()]);
  if (!data) return null;
  if (!data.students.length) return <Empty title={t("empty")} text={t("emptyText")} label={t("book")} />;
  return data.students.map((student) => (
    <section key={student.id} aria-labelledby={`plan-${student.id}`} className="flex min-w-0 flex-col gap-4">
      <Due student={student} />
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <Card className="flex flex-col gap-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id={`plan-${student.id}`} className="text-lg font-extrabold">
              {student.student_name} · {student.course}
            </h2>
            <SubscriptionBadge status={student.status} />
          </div>
          <p className="text-2xl font-extrabold">
            {formatMoney(student.price_minor, student.currency, locale)}{" "}
            <span className="text-sm font-semibold text-muted">{t("aMonth")}</span>
          </p>
          <p className="text-sm">
            {student.plan} · {t("content", { count: student.classes, minutes: student.minutes })}
          </p>
          {student.paid_until && (
            <p className="text-sm text-muted">
              {t("paidUntil", {
                day: format.dateTime(new Date(student.paid_until), { dateStyle: "long", timeZone: "UTC" }),
                left: student.left,
              })}
            </p>
          )}
          {student.end_reason === "left" && student.status === "active" && <Badge tone="warning">{t("stopping")}</Badge>}
          {student.status !== "ended" && student.end_reason !== "left" && (
            <StopPlan
              id={student.id}
              student={student.student_name}
              left={student.left}
              amount={formatMoney(Math.floor((student.price_minor * student.left) / student.classes), student.currency, locale)}
            />
          )}
        </Card>
        <Card>
          <h3 className="text-[17px] font-extrabold">{t("reports")}</h3>
          {student.reports.length ? (
            <ul className="divide-y divide-line">
              {student.reports.map((report) => (
                <li key={report.id} className="flex flex-col gap-1.5 py-3.5 text-sm leading-relaxed">
                  <p className="flex flex-wrap items-center justify-between gap-2">
                    <b>{format.dateTime(new Date(`${report.month}-01`), { month: "long", year: "numeric", timeZone: "UTC" })}</b>
                    <Badge tone="primary">{t("rating", { rating: report.rating })}</Badge>
                  </p>
                  <p className="whitespace-pre-line">{report.progress}</p>
                  {report.next_goals && (
                    <p className="whitespace-pre-line">
                      <b>{t("goals")}</b> {report.next_goals}
                    </p>
                  )}
                  <p className="text-[13px] text-muted">{report.teacher}</p>
                </li>
              ))}
            </ul>
          ) : (
            <p className="py-3 text-sm text-muted">{t("noReports")}</p>
          )}
        </Card>
      </div>
    </section>
  ));
}
