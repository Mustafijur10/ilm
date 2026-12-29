import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, type Tone } from "@/components/ui/display";
import { LinkTabs } from "@/components/ui/link-tabs";
import { TextLink } from "@/features/auth/parts";
import { MonthBars, type Month } from "@/features/growth/month-bars";
import { ShareBars } from "@/features/growth/share-bars";
import { INCOME, type Income } from "@/features/growth/types";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";

const RANGES = ["today", "7d", "30d", "year"] as const;

type Change = { value: number; before: number };
type Work = { count: number };
type Data = {
  kpis: {
    revenue?: Change;
    started?: Change;
    conversion?: { value: number | null };
    collection?: { value: number | null };
    tutors?: { value: number; female_percent: number | null; new: number };
    students?: { value: number };
    retention?: { value: number | null };
  };
  goals: { conversion: number; collection: number; retention: number };
  money: { months: Omit<Month, "short" | "long">[]; mix: Income } | null;
  attention: {
    reports?: Work & { high: number };
    messages?: Work;
    approvals?: Work;
    verifications?: Work & { oldest: string | null };
    no_match?: Work;
    late_fees?: Work & { amount_minor: number };
    transfers?: Work;
  };
  areas:
    | {
        id: number;
        name: string;
        is_live: boolean;
        tutors: number;
        female_percent: number | null;
        passes: boolean;
        open: number;
        started: number;
        conversion: number | null;
        waitlist: number;
      }[]
    | null;
  gate: { min_tutors: number; min_female_percent: number };
};

const WORK: Record<keyof Data["attention"], { href: string; tone: string }> = {
  reports: { href: "/admin/reports", tone: "bg-danger-soft text-danger-ink" },
  late_fees: { href: "/admin/placements?tab=overdue", tone: "bg-accent-soft text-accent-ink" },
  no_match: { href: "/admin/requirements", tone: "bg-accent-soft text-accent-ink" },
  transfers: { href: "/admin/payments?tab=checking", tone: "bg-accent-soft text-accent-ink" },
  approvals: { href: "/admin/approvals", tone: "bg-info-soft text-info-ink" },
  verifications: { href: "/admin/tutors", tone: "bg-info-soft text-info-ink" },
  messages: { href: "/admin/messages", tone: "bg-info-soft text-info-ink" },
};

function Kpi({
  label,
  value,
  badge,
  tone,
  note,
}: {
  label: string;
  value: string;
  badge?: string;
  tone?: Tone;
  note?: string;
}) {
  return (
    <div className="flex flex-col gap-2 rounded-[18px] border border-line bg-surface p-[18px]">
      <h2 className="text-[13px] font-semibold text-muted">{label}</h2>
      <p className="text-[26px] leading-tight font-extrabold">{value}</p>
      <p className="flex flex-wrap items-center gap-1.5 text-xs text-muted">
        {badge && <Badge tone={tone}>{badge}</Badge>}
        {note}
      </p>
    </div>
  );
}

export async function Dashboard({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const range = RANGES.find((item) => item === raw.range) ?? "30d";
  const [t, finance, format, locale, user, answer] = await Promise.all([
    getTranslations("dashboard"),
    getTranslations("finance"),
    getFormatter(),
    getLocale(),
    getCurrentUser(),
    apiAsVisitor<{ data: Data }>(`/admin/dashboard?range=${range}`),
  ]);
  if (!answer || !user) return null;
  const { kpis, goals, money: ledger, attention, areas, gate } = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  const percent = (value: number | null) => (value === null ? "—" : `${number(value)}%`);
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const monthName = (month: string, style: { month: "short" | "long"; year?: "numeric" }) =>
    format.dateTime(new Date(`${month}-01`), { ...style, timeZone: "UTC" });

  /** Growth against the same number of days before; nothing to compare with shows no badge. */
  function change({ value, before }: Change) {
    if (before <= 0) return {};
    const growth = Math.round((100 * (value - before)) / before);
    return {
      badge: `${growth < 0 ? "−" : "+"}${number(Math.abs(growth))}%`,
      tone: (growth < 0 ? "danger" : "success") as Tone,
    };
  }
  function goal(value: number | null, target: number) {
    if (value === null) return { note: t("goal", { percent: number(target) }) };
    const met = value >= target;
    return {
      badge: t(met ? "onTarget" : "below"),
      tone: (met ? "success" : "warning") as Tone,
      note: t("goal", { percent: number(target) }),
    };
  }

  const works = (Object.keys(WORK) as (keyof typeof WORK)[]).filter((key) => attention[key]);
  const details: Partial<Record<keyof typeof WORK, string>> = {
    reports: attention.reports && t("work.reportsNote", { count: attention.reports.high }),
    late_fees: attention.late_fees && money(attention.late_fees.amount_minor),
    verifications: attention.verifications?.oldest
      ? t("work.oldest", { time: format.relativeTime(new Date(attention.verifications.oldest)) })
      : undefined,
  };
  const started = (areas ?? []).filter(({ started }) => started > 0);
  const most = Math.max(1, ...started.map((area) => area.started));

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 className="text-[26px] leading-tight font-extrabold tracking-[-0.02em]">
            {t("hello", { name: user.name })}
          </h2>
          <p className="mt-1 text-sm text-muted">{t("intro")}</p>
        </div>
        <div className="flex max-w-full flex-wrap items-center gap-2.5">
          <LinkTabs
            label={t("range")}
            current={range}
            tabs={RANGES.map((id) => ({
              id,
              href: id === "30d" ? "/admin" : `/admin?range=${id}`,
              label: t(`ranges.${id}`),
            }))}
          />
          {user.permissions.includes("manage_placements") && (
            <ButtonLink href="/admin/requirements/new">{t("newRequirement")}</ButtonLink>
          )}
        </div>
      </div>

      {Object.keys(kpis).length > 0 && (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
          {kpis.revenue && (
            <Kpi
              label={t("kpi.revenue")}
              value={money(kpis.revenue.value)}
              {...change(kpis.revenue)}
              note={t("before")}
            />
          )}
          {kpis.started && (
            <Kpi
              label={t("kpi.started")}
              value={number(kpis.started.value)}
              {...change(kpis.started)}
              note={t("before")}
            />
          )}
          {kpis.conversion && (
            <Kpi
              label={t("kpi.conversion")}
              value={percent(kpis.conversion.value)}
              {...goal(kpis.conversion.value, goals.conversion)}
            />
          )}
          {kpis.collection && (
            <Kpi
              label={t("kpi.collection")}
              value={percent(kpis.collection.value)}
              {...goal(kpis.collection.value, goals.collection)}
            />
          )}
          {kpis.tutors && (
            <Kpi
              label={t("kpi.tutors")}
              value={number(kpis.tutors.value)}
              badge={kpis.tutors.new > 0 ? `+${number(kpis.tutors.new)}` : undefined}
              tone="success"
              note={t("female", { percent: percent(kpis.tutors.female_percent) })}
            />
          )}
          {kpis.students && (
            <Kpi label={t("kpi.students")} value={number(kpis.students.value)} note={t("studentsNote")} />
          )}
          {kpis.retention && (
            <Kpi
              label={t("kpi.retention")}
              value={percent(kpis.retention.value)}
              {...goal(kpis.retention.value, goals.retention)}
            />
          )}
        </div>
      )}

      {ledger && (
        <div className="grid items-start gap-5 lg:grid-cols-[1.6fr_1fr]">
          <Card>
            <div className="mb-3 flex items-start justify-between gap-3">
              <div>
                <h2 className="text-[17px] font-extrabold">{t("revenueCost")}</h2>
                <p className="text-[13px] text-muted">{t("lastMonths")}</p>
              </div>
              <TextLink href="/admin/finance" className="text-sm">
                {t("openFinance")} →
              </TextLink>
            </div>
            <MonthBars
              months={ledger.months.map((row) => ({
                ...row,
                short: monthName(row.month, { month: "short" }),
                long: monthName(row.month, { month: "long", year: "numeric" }),
              }))}
            />
          </Card>
          <Card>
            <h2 className="text-[17px] font-extrabold">{t("mix")}</h2>
            <p className="mb-3.5 text-[13px] text-muted">{t(`ranges.${range}`)}</p>
            {INCOME.some((name) => ledger.mix[name] > 0) ? (
              <ShareBars
                rows={INCOME.map((name) => ({ key: name, label: finance(`income.${name}`), minor: ledger.mix[name] }))}
              />
            ) : (
              <p className="text-sm text-muted">{t("noRevenue")}</p>
            )}
          </Card>
        </div>
      )}

      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <h2 className="text-[17px] font-extrabold">{t("attention")}</h2>
          {works.length === 0 && <p className="text-sm text-muted">{t("allDone")}</p>}
          {works.map((key) => (
            <Link
              key={key}
              href={WORK[key].href}
              className={cn("flex items-center gap-3.5 rounded-[14px] p-3.5", WORK[key].tone)}
            >
              <b className="min-w-10 text-[22px]">{number(attention[key]!.count)}</b>
              <span className="flex flex-1 flex-col">
                <b className="text-sm text-ink">{t(`work.${key}`)}</b>
                {details[key] && <span className="text-xs text-muted">{details[key]}</span>}
              </span>
              <b aria-hidden="true">→</b>
            </Link>
          ))}
        </Card>
        {areas && (
          <Card className="flex flex-col gap-3.5">
            <div>
              <h2 className="text-[17px] font-extrabold">{t("byArea")}</h2>
              <p className="text-[13px] text-muted">{t(`ranges.${range}`)}</p>
            </div>
            {started.length === 0 ? (
              <p className="text-sm text-muted">{t("noneStarted")}</p>
            ) : (
              <dl className="grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-2.5 text-sm">
                {started
                  .toSorted((a, b) => b.started - a.started)
                  .map((area) => (
                    <div key={area.id} className="contents">
                      <dt>{area.name}</dt>
                      <dd className="flex items-center gap-2">
                        <span
                          aria-hidden="true"
                          className="h-4 rounded-r-[4px] bg-primary"
                          style={{ width: `${(82 * area.started) / most}%` }}
                        />
                        <b>{number(area.started)}</b>
                      </dd>
                    </div>
                  ))}
              </dl>
            )}
          </Card>
        )}
      </div>

      {areas && (
        <section className="flex flex-col gap-3">
          <div className="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h2 className="text-[17px] font-extrabold">{t("areas")}</h2>
              <p className="text-[13px] text-muted">
                {t("gate", {
                  tutors: number(gate.min_tutors),
                  percent: number(gate.min_female_percent),
                })}
              </p>
            </div>
            {user.permissions.includes("manage_catalog") && (
              <TextLink href="/admin/catalog" className="text-sm">
                {t("manageAreas")} →
              </TextLink>
            )}
          </div>
          {areas.length === 0 ? (
            <EmptyState title={t("noAreas")} />
          ) : (
            <DataTable
              caption={t("areas")}
              rows={areas}
              rowKey={({ id }) => String(id)}
              columns={[
                { key: "name", header: t("columns.area"), cell: ({ name }) => <b>{name}</b> },
                {
                  key: "status",
                  header: t("columns.status"),
                  cell: ({ is_live, passes }) => (
                    <Badge tone={is_live ? "success" : passes ? "info" : "neutral"}>
                      {t(`status.${is_live ? "live" : passes ? "ready" : "building"}`)}
                    </Badge>
                  ),
                },
                { key: "tutors", header: t("columns.tutors"), cell: (area) => number(area.tutors) },
                {
                  key: "female",
                  header: t("columns.female"),
                  cell: (area) => percent(area.female_percent),
                },
                { key: "open", header: t("columns.open"), cell: (area) => number(area.open) },
                {
                  key: "started",
                  header: t("columns.started"),
                  cell: (area) => number(area.started),
                },
                {
                  key: "conversion",
                  header: t("columns.conversion"),
                  cell: (area) => percent(area.conversion),
                },
                {
                  key: "waitlist",
                  header: t("columns.waitlist"),
                  cell: (area) => (area.waitlist ? number(area.waitlist) : "—"),
                },
              ]}
            />
          )}
        </section>
      )}
    </>
  );
}
