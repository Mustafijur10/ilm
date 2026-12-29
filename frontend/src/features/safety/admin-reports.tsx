import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Badge, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { TextLink } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import type { Role } from "@/lib/session";
import { ReopenAccount } from "./actions";
import type { ReportType } from "./types";

export type Severity = "high" | "medium" | "low";
export const SEVERITY_TONES: Record<Severity, Tone> = {
  high: "danger",
  medium: "warning",
  low: "info",
};

export type ReportRow = {
  id: number;
  reference: string;
  type: ReportType;
  severity: Severity;
  due_at: string;
  resolved_at: string | null;
  outcome: "settled" | "warned" | "suspended" | "no_action" | null;
  created_at: string;
  by: string;
  about: string | null;
  summary: string;
  late: boolean;
};

type List = {
  data: ReportRow[];
  meta: { current_page: number; last_page: number };
  stats: {
    open: number;
    high: number;
    on_time_percent: number | null;
    average_hours: number | null;
    per_placement_percent: number | null;
  };
};
type Suspended = {
  user_id: number;
  name: string;
  role: Role;
  reason: string;
  by: string | null;
  created_at: string;
};

async function SuspendedAccounts() {
  const [t, roles, format, answer] = await Promise.all([
    getTranslations("adminReports"),
    getTranslations("roles"),
    getFormatter(),
    apiAsVisitor<{ data: Suspended[] }>("/admin/suspensions"),
  ]);
  if (!answer?.data.length) return <EmptyState title={t("noneSuspended")} />;
  return (
    <DataTable
      caption={t("tabs.suspended")}
      rows={answer.data}
      rowKey={({ user_id }) => String(user_id)}
      columns={[
        {
          key: "name",
          header: t("account"),
          cell: ({ name, role }) => (
            <>
              <b>{name}</b> <span className="text-muted">{roles(role)}</span>
            </>
          ),
        },
        { key: "reason", header: t("reason"), cell: ({ reason }) => reason },
        {
          key: "since",
          header: t("since"),
          cell: ({ created_at, by }) =>
            [format.dateTime(new Date(created_at), { dateStyle: "medium" }), by]
              .filter(Boolean)
              .join(" · "),
        },
        {
          key: "action",
          header: t("action"),
          cell: ({ user_id, name }) => <ReopenAccount user={user_id} name={name} />,
        },
      ]}
    />
  );
}

export async function AdminReports({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const tab = (["resolved", "suspended"] as const).find((item) => item === raw.tab) ?? "open";
  const page = /^\d{1,5}$/.test(String(raw.page)) ? String(raw.page) : "1";
  const [t, report, words, format, locale, list] = await Promise.all([
    getTranslations("adminReports"),
    getTranslations("report"),
    getTranslations("notifications"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<List>(
      `/admin/reports?tab=${tab === "resolved" ? "resolved" : "open"}&page=${page}`,
    ),
  ]);
  if (!list) return null;
  const { stats } = list;
  const number = (value: number | null, unit = "") =>
    value === null
      ? "—"
      : `${formatNumber(value, locale, Number.isInteger(value) ? 0 : 1)}${unit}`;

  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          label={t("stats.open")}
          value={number(stats.open)}
          note={t("stats.high", { count: stats.high })}
        />
        <StatCard
          label={t("stats.onTime")}
          value={number(stats.on_time_percent, "%")}
          note={t("stats.month")}
        />
        <StatCard
          label={t("stats.average")}
          value={
            stats.average_hours === null ? "—" : t("hours", { hours: number(stats.average_hours) })
          }
          note={t("stats.averageGoal")}
        />
        <StatCard
          label={t("stats.perPlacement")}
          value={number(stats.per_placement_percent, "%")}
          note={t("stats.perPlacementGoal")}
        />
      </div>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={(["open", "resolved", "suspended"] as const).map((id) => ({
          id,
          href: id === "open" ? "/admin/reports" : `/admin/reports?tab=${id}`,
          label: t(`tabs.${id}`),
        }))}
      />
      {tab === "suspended" ? (
        <SuspendedAccounts />
      ) : list.data.length === 0 ? (
        <EmptyState title={t(tab === "open" ? "none" : "noneResolved")} />
      ) : (
        <DataTable
          caption={t(`tabs.${tab}`)}
          rows={list.data}
          rowKey={({ id }) => String(id)}
          columns={[
            {
              key: "report",
              header: t("report"),
              cell: (row) => (
                <div className="flex max-w-md flex-col items-start gap-1">
                  <Badge tone={SEVERITY_TONES[row.severity]}>
                    {t(`severities.${row.severity}`)} · {report(`types.${row.type}`)}
                  </Badge>
                  <TextLink href={`/admin/reports/${row.id}`}>{row.reference}</TextLink>
                  <span>{row.summary}</span>
                </div>
              ),
            },
            { key: "by", header: t("reporter"), cell: ({ by }) => by },
            { key: "about", header: t("about"), cell: ({ about }) => about ?? "—" },
            {
              key: "time",
              header: t(tab === "open" ? "answerBy" : "outcome"),
              cell: (row) =>
                row.resolved_at ? (
                  <>
                    {row.outcome && <b>{t(`outcomes.${row.outcome}`)}</b>}
                    <div className="text-xs text-muted">
                      {format.dateTime(new Date(row.resolved_at), { dateStyle: "medium" })}
                    </div>
                  </>
                ) : (
                  <span className={cn("font-bold", row.late && "text-danger-ink")}>
                    {format.relativeTime(new Date(row.due_at))}
                    {row.late && <span className="block text-xs">{t("late")}</span>}
                  </span>
                ),
            },
          ]}
        />
      )}
      {tab !== "suspended" && (
        <Pager
          current={list.meta.current_page}
          last={list.meta.last_page}
          href={(next) => `/admin/reports?tab=${tab}&page=${next}`}
          labels={{ pages: words("pages"), previous: words("previous"), next: words("next") }}
        />
      )}
    </>
  );
}
