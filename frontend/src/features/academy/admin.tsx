import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Button, buttonClass } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { When } from "@/features/classes/parts";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import {
  ChangeStudent,
  CourseForm,
  EnrolStudent,
  FinishTrial,
  MoveSession,
  PlanForm,
  RulesForm,
  ScheduleTrial,
  type AcademyRules,
  type AdminCourse,
  type AdminPlan,
  type EnrolLists,
  type OpenTrial,
} from "./admin-actions";
import { countriesOf, countryName } from "./countries";
import { InZone, SessionBadge, SubscriptionBadge } from "./parts";
import { MarkSession } from "./teacher-actions";
import type { Course, SessionStatus, Subscription, Zones } from "./types";

type Raw = Record<string, string | string[] | undefined>;
type TrialStatus = "new" | "scheduled" | "done" | "missed";
type Trial = OpenTrial & { course: string; status: TrialStatus; message: string | null; staff_note: string | null; created_at: string };
type Session = {
  id: number;
  starts_at: string;
  minutes: number;
  status: SessionStatus;
  student: string;
  timezone: string;
  country: string;
  course: string;
  teacher: string;
};
type Overview = {
  stats: {
    students: number;
    countries: number;
    today: number;
    attendance_percent: number | null;
    retention_percent: number | null;
    to_mark: number;
  };
  today: Session[];
  late: Session[];
  trials: Trial[];
};

const TABS = { today: "manage_classes", students: "manage_classes", plans: "change_fees" } as const;
const TRIAL: Record<TrialStatus, Tone> = { new: "warning", scheduled: "info", done: "success", missed: "danger" };
const passed = (moment: string) => Date.parse(moment) <= Date.now();

export async function AdminAcademy({ searchParams }: { searchParams: Promise<Raw> }) {
  const [t, user, raw] = await Promise.all([getTranslations("academyAdmin"), requireArea("admin"), searchParams]);
  const mine = (Object.keys(TABS) as (keyof typeof TABS)[]).filter((tab) => user.permissions.includes(TABS[tab]));
  const tab = mine.find((item) => item === raw.tab) ?? mine[0];
  return (
    <>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={mine.map((id) => ({ id, href: `/admin/academy?tab=${id}`, label: t(`tabs.${id}`) }))}
      />
      {tab === "today" && <Today />}
      {tab === "students" && <Students raw={raw} />}
      {tab === "plans" && <Plans />}
    </>
  );
}

/** What the form for a new student offers. */
async function loadLists(): Promise<EnrolLists | null> {
  const [locale, answer] = await Promise.all([
    getLocale(),
    apiAsVisitor<{ data: { courses: Course[]; plans: EnrolLists["plans"]; zones: Zones } }>("/academy"),
  ]);
  return answer && { ...answer.data, countries: countriesOf(answer.data.zones, locale) };
}

async function SessionList({ sessions }: { sessions: Session[] }) {
  const [t, locale] = await Promise.all([getTranslations("academyAdmin"), getLocale()]);
  return (
    <ul className="divide-y divide-line">
      {sessions.map((session) => (
        <li key={session.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
          <span className="min-w-0 flex-[1_1_200px]">
            <b className="block">
              <InZone value={session.starts_at} />
            </b>
            <span className="block text-[13px] text-muted">
              <InZone value={session.starts_at} zone={session.timezone} style="time" />
            </span>
            {session.course} · {session.student} · {session.teacher} · {countryName(session.country, locale)}
          </span>
          {session.status !== "planned" ? (
            <SessionBadge status={session.status} />
          ) : passed(session.starts_at) ? (
            <MarkSession id={session.id} student={session.student} api="/admin/academy" />
          ) : (
            <Badge tone="info">{t("upcoming")}</Badge>
          )}
          {session.status === "planned" && (
            <MoveSession id={session.id} student={session.student} starts={session.starts_at} zone={session.timezone} />
          )}
        </li>
      ))}
    </ul>
  );
}

async function Today() {
  const [t, locale, answer, lists] = await Promise.all([
    getTranslations("academyAdmin"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/admin/academy"),
    loadLists(),
  ]);
  if (!answer) return null;
  const { stats, today, late, trials } = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  const percent = (value: number | null) => (value === null ? "—" : `${number(value)}%`);
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("stats.students")} value={number(stats.students)} note={t("stats.countries", { count: stats.countries })} />
        <StatCard label={t("stats.today")} value={number(stats.today)} note={t("stats.toMark", { count: stats.to_mark })} />
        <StatCard label={t("stats.attendance")} value={percent(stats.attendance_percent)} />
        <StatCard label={t("stats.retention")} value={percent(stats.retention_percent)} note={t("stats.goal")} />
      </div>
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="flex min-w-0 flex-col gap-5">
          {late.length > 0 && (
            <Card>
              <h2 className="text-[17px] font-extrabold">{t("late")}</h2>
              <SessionList sessions={late} />
            </Card>
          )}
          <Card>
            <h2 className="text-[17px] font-extrabold">{t("todayTitle")}</h2>
            <p className="text-[13px] text-muted">{t("todayText")}</p>
            {today.length ? <SessionList sessions={today} /> : <p className="py-3 text-sm text-muted">{t("noToday")}</p>}
          </Card>
        </div>
        <Card>
          <h2 className="text-[17px] font-extrabold">{t("trials")}</h2>
          {trials.length ? (
            <ul className="divide-y divide-line">
              {trials.map((trial) => (
                <li key={trial.id} className="flex flex-col gap-2.5 py-3.5 text-sm">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <b>{trial.name}</b>
                    <Badge tone={TRIAL[trial.status]}>{t(`trialStatus.${trial.status}`)}</Badge>
                  </div>
                  <p>
                    {countryName(trial.country, locale)} · {trial.course} · {t("years", { age: trial.student_age })}
                    {trial.teacher_gender && ` · ${t(trial.teacher_gender === "female" ? "female" : "male")}`}
                  </p>
                  {trial.message && <p className="text-muted">{trial.message}</p>}
                  {trial.staff_note && <p className="text-muted">{trial.staff_note}</p>}
                  <p className="text-[13px] text-muted">
                    {trial.starts_at ? (
                      <>
                        <InZone value={trial.starts_at} /> · {trial.teacher?.name}
                      </>
                    ) : (
                      <When value={trial.created_at} />
                    )}
                  </p>
                  <div className="flex flex-wrap gap-2">
                    {trial.status !== "done" && <ScheduleTrial trial={trial} />}
                    <a
                      href={`https://wa.me/${trial.phone.replace(/\D/g, "")}`}
                      target="_blank"
                      rel="noreferrer"
                      aria-label={t("whatsappOf", { name: trial.name })}
                      className={buttonClass({ variant: "outline", size: "sm" })}
                    >
                      WhatsApp
                    </a>
                    {lists && trial.status !== "new" && <EnrolStudent trial={trial} lists={lists} />}
                    <FinishTrial id={trial.id} name={trial.name} />
                  </div>
                </li>
              ))}
            </ul>
          ) : (
            <p className="py-3 text-sm text-muted">{t("noTrials")}</p>
          )}
        </Card>
      </div>
    </>
  );
}

const STATUSES = ["active", "waiting", "ended"] as const;
type Row = Subscription & { phone: string; attendance_percent: number | null; paid_until: string | null };

async function Students({ raw }: { raw: Raw }) {
  const status = STATUSES.find((item) => item === raw.status) ?? "";
  const search = String(raw.search ?? "").slice(0, 60);
  const page = /^[1-9]\d{0,3}$/.test(String(raw.page)) ? String(raw.page) : "";
  const query = (values: Record<string, string>) =>
    new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString();
  const [t, all, format, locale, answer, lists] = await Promise.all([
    getTranslations("academyAdmin"),
    getTranslations("academy.status"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: Row[]; meta: { current_page: number; last_page: number } }>(
      `/admin/academy/students?${query({ status, search, page })}`,
    ),
    loadLists(),
  ]);
  const classes = await getTranslations("classes");
  if (!answer) return null;
  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <form className="flex flex-wrap items-end gap-2.5" key={query({ status, search })}>
          <input type="hidden" name="tab" value="students" />
          <SelectField label={t("status")} name="status" defaultValue={status}>
            <option value="">{t("anyStatus")}</option>
            {STATUSES.map((item) => (
              <option key={item} value={item}>
                {all(item)}
              </option>
            ))}
          </SelectField>
          <TextField label={t("search")} name="search" type="search" defaultValue={search} />
          <Button type="submit" variant="outline" className="min-h-12">
            {t("show")}
          </Button>
        </form>
        {lists && <EnrolStudent lists={lists} />}
      </div>
      {answer.data.length ? (
        <DataTable
          caption={t("tabs.students")}
          rows={answer.data}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "student",
              header: t("columns.student"),
              cell: (row) => (
                <>
                  <b>
                    {row.student_name}, {formatNumber(row.student_age, locale)}
                  </b>
                  <span className="block text-[13px] text-muted">
                    {row.family} · <span dir="ltr">{row.phone}</span>
                  </span>
                </>
              ),
            },
            { key: "country", header: t("columns.country"), cell: (row) => countryName(row.country, locale) },
            {
              key: "course",
              header: t("columns.course"),
              cell: (row) => (
                <>
                  {row.course}
                  <span className="block text-[13px] text-muted">
                    {row.plan} · {formatMoney(row.price_minor, row.currency, locale)}
                  </span>
                </>
              ),
            },
            { key: "teacher", header: t("columns.teacher"), cell: (row) => row.teacher.name },
            {
              key: "attendance",
              header: t("columns.attendance"),
              cell: (row) => (row.attendance_percent === null ? "—" : `${formatNumber(row.attendance_percent, locale)}%`),
            },
            {
              key: "until",
              header: t("columns.until"),
              cell: (row) =>
                row.paid_until ? format.dateTime(new Date(row.paid_until), { dateStyle: "medium", timeZone: "UTC" }) : "—",
            },
            { key: "status", header: t("columns.status"), cell: (row) => <SubscriptionBadge status={row.status} /> },
            {
              key: "action",
              header: t("columns.action"),
              cell: (row) => row.status !== "ended" && <ChangeStudent student={row} />,
            },
          ]}
        />
      ) : (
        <EmptyState title={t("noStudents")} />
      )}
      <Pager
        current={answer.meta.current_page}
        last={answer.meta.last_page}
        href={(next) => `/admin/academy?${query({ tab: "students", status, search, page: String(next) })}`}
        labels={{ pages: classes("pages"), previous: classes("previous"), next: classes("next") }}
      />
    </>
  );
}

async function Plans() {
  const [t, answer, rules] = await Promise.all([
    getTranslations("academyAdmin"),
    apiAsVisitor<{ data: { plans: AdminPlan[]; courses: AdminCourse[] } }>("/admin/academy/plans"),
    apiAsVisitor<{ data: AcademyRules }>("/admin/settings/academy"),
  ]);
  if (!answer) return null;
  return (
    <>
      <p className="text-sm text-muted">{t("plansText")}</p>
      <div className="grid items-start gap-5 lg:grid-cols-2 xl:grid-cols-3">
        {answer.data.plans.map((plan) => (
          <PlanForm key={plan.id} plan={plan} />
        ))}
      </div>
      {rules && <RulesForm rules={rules.data} />}
      <Card>
        <h2 className="text-[17px] font-extrabold">{t("courses")}</h2>
        <ul className="divide-y divide-line">
          {answer.data.courses.map((course) => (
            <li key={course.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
              <span className="min-w-0 flex-1">
                <b className="block">{course.title_en}</b>
                <span className="text-muted">{course.title_bn}</span>
              </span>
              {!course.is_active && <Badge>{t("hidden")}</Badge>}
              <CourseForm course={course} />
            </li>
          ))}
        </ul>
      </Card>
    </>
  );
}
