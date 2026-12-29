import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import {
  Badge,
  Card,
  DataTable,
  EmptyState,
  StatCard,
  type Tone,
} from "@/components/ui/display";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { DecisionForm } from "./decision-form";

const ROLES = ["guardian", "tutor", "family"] as const;
type ApprovalRole = (typeof ROLES)[number];

const ROLE_TONES: Record<ApprovalRole, Tone> = {
  guardian: "info",
  tutor: "primary",
  family: "warning",
};

type Account = {
  id: number;
  name: string;
  phone: string;
  email: string | null;
  role: ApprovalRole;
  area: string | null;
  gender: "female" | "male" | null;
  status: "pending_review" | "info_requested" | "active" | "rejected" | "suspended";
  phone_verified: boolean;
  registered_at: string;
};

type List = {
  data: Account[];
  meta: { current_page: number; last_page: number };
  stats: {
    waiting: number;
    approved_today: number;
    average_minutes: number | null;
    rejected_this_week: number;
  };
};

type Details = {
  data: Account;
  checks: {
    phone_verified: boolean;
    identity_missing: boolean;
    area_live: boolean | null;
    same_name: number;
    same_connection: number;
    blocked_connection: boolean;
  };
};

type Query = { role?: ApprovalRole; page?: number; user?: number };

function hrefFor(query: Query) {
  const params = new URLSearchParams(
    Object.entries(query)
      .filter(([, value]) => value !== undefined)
      .map(([key, value]) => [key, String(value)]),
  );
  return `/admin/approvals${params.size ? `?${params}` : ""}`;
}

function toId(value: unknown) {
  const number = Number(value);
  return Number.isSafeInteger(number) && number > 0 ? number : undefined;
}

export async function Approvals({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const role = ROLES.find((item) => item === raw.role);
  const page = toId(raw.page);
  const [t, format, locale, list] = await Promise.all([
    getTranslations("approvals"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<List>(
      `/admin/approvals?${new URLSearchParams({ page: String(page ?? 1), ...(role && { role }) })}`,
    ),
  ]);
  if (!list) return null;

  const selectedId = toId(raw.user) ?? list.data[0]?.id;
  const details = selectedId
    ? await apiAsVisitor<Details>(`/admin/approvals/${selectedId}`)
    : null;

  const number = (value: number) => formatNumber(value, locale);
  const place = (account: Account) => account.area ?? t("abroad");
  const average = list.stats.average_minutes;

  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("stats.waiting")} value={number(list.stats.waiting)} />
        <StatCard label={t("stats.approved")} value={number(list.stats.approved_today)} />
        <StatCard
          label={t("stats.average")}
          value={
            average === null
              ? "—"
              : average < 60
                ? t("minutes", { n: number(average) })
                : t("hours", { n: number(Math.round(average / 60)) })
          }
        />
        <StatCard
          label={t("stats.rejected")}
          value={number(list.stats.rejected_this_week)}
        />
      </div>

      <nav
        aria-label={t("filter")}
        className="flex max-w-full gap-1 self-start overflow-x-auto rounded-xl border border-line bg-surface p-1"
      >
        {[undefined, ...ROLES].map((item) => (
          <Link
            key={item ?? "all"}
            href={hrefFor({ role: item })}
            aria-current={item === role ? "page" : undefined}
            className={cn(
              "flex min-h-10 items-center rounded-[10px] px-4 text-sm font-bold whitespace-nowrap",
              item === role ? "bg-primary text-on-primary" : "text-muted",
            )}
          >
            {t(`tabs.${item ?? "all"}`)}
          </Link>
        ))}
      </nav>

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
        <div className="flex min-w-0 flex-col gap-4">
          {list.data.length === 0 ? (
            <EmptyState title={t("emptyTitle")} text={t("emptyText")} />
          ) : (
            <DataTable
              caption={t("caption")}
              rows={list.data}
              rowKey={(row) => String(row.id)}
              selectedKey={String(details?.data.id)}
              columns={[
                {
                  key: "user",
                  header: t("columns.user"),
                  cell: (row) => (
                    <Link
                      href={`${hrefFor({ role, page, user: row.id })}#review`}
                      aria-current={row.id === details?.data.id ? "true" : undefined}
                      className="block py-1 hover:underline"
                    >
                      <span className="block font-bold">{row.name}</span>
                      <span dir="ltr" className="text-xs text-muted">
                        {row.phone}
                      </span>
                    </Link>
                  ),
                },
                {
                  key: "role",
                  header: t("columns.role"),
                  cell: (row) => (
                    <Badge tone={ROLE_TONES[row.role]}>{t(`roles.${row.role}`)}</Badge>
                  ),
                },
                { key: "area", header: t("columns.area"), cell: place },
                {
                  key: "registered",
                  header: t("columns.registered"),
                  cell: (row) =>
                    format.dateTime(new Date(row.registered_at), {
                      day: "numeric",
                      month: "short",
                      hour: "numeric",
                      minute: "2-digit",
                    }),
                },
                {
                  key: "status",
                  header: t("columns.status"),
                  cell: (row) => (
                    <Badge tone={row.status === "info_requested" ? "warning" : "neutral"}>
                      {t(`status.${row.status}`)}
                    </Badge>
                  ),
                },
              ]}
            />
          )}
          {list.meta.last_page > 1 && (
            <nav aria-label={t("pages")} className="flex justify-between text-sm font-bold">
              {list.meta.current_page > 1 ? (
                <Link href={hrefFor({ role, page: list.meta.current_page - 1 })}>
                  ← {t("previous")}
                </Link>
              ) : (
                <span />
              )}
              {list.meta.current_page < list.meta.last_page && (
                <Link href={hrefFor({ role, page: list.meta.current_page + 1 })}>
                  {t("next")} →
                </Link>
              )}
            </nav>
          )}
        </div>

        {details && (
          <Card id="review" aria-label={t("review")} className="flex flex-col gap-4">
            <h2 className="text-[17px] font-extrabold">{t("review")}</h2>
            <div>
              <p className="text-lg font-extrabold">{details.data.name}</p>
              <p className="mt-0.5 text-[13px] text-muted">
                {t(`roles.${details.data.role}`)} · {place(details.data)} ·{" "}
                <a href={`tel:${details.data.phone}`} dir="ltr" className="underline">
                  {details.data.phone}
                </a>
                {details.data.gender && <> · {t(`gender.${details.data.gender}`)}</>}
              </p>
              {details.data.email && (
                <p className="text-[13px] break-all text-muted">{details.data.email}</p>
              )}
            </div>
            <dl className="flex flex-col gap-2.5 text-sm">
              {details.data.role === "tutor" && (
                <Check
                  label={t("checks.identity")}
                  value={t(details.checks.identity_missing ? "no" : "yes")}
                  good={!details.checks.identity_missing}
                />
              )}
              {details.checks.area_live !== null && (
                <Check
                  label={t("checks.areaLive")}
                  value={t(details.checks.area_live ? "yes" : "no")}
                  good={details.checks.area_live}
                />
              )}
              <Check
                label={t("checks.phone")}
                value={t(details.checks.phone_verified ? "yes" : "no")}
                good={details.checks.phone_verified}
              />
              <Check
                label={t("checks.sameName")}
                value={
                  details.checks.same_name ? number(details.checks.same_name) : t("none")
                }
                good={!details.checks.same_name}
              />
              <Check
                label={t("checks.sameConnection")}
                value={
                  details.checks.same_connection
                    ? number(details.checks.same_connection)
                    : t("none")
                }
                good={!details.checks.same_connection}
              />
              <Check
                label={t("checks.blocked")}
                value={t(details.checks.blocked_connection ? "yes" : "no")}
                good={!details.checks.blocked_connection}
              />
            </dl>
            <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] leading-normal text-muted">
              {t(details.data.role === "tutor" ? "adviceTutor" : "adviceOther")}
            </p>
            {details.data.status === "pending_review" ||
            details.data.status === "info_requested" ? (
              <DecisionForm
                key={details.data.id}
                userId={details.data.id}
                next={hrefFor({ role })}
              />
            ) : (
              <Badge>{t(`status.${details.data.status}`)}</Badge>
            )}
          </Card>
        )}
      </div>
    </>
  );
}

function Check({ label, value, good }: { label: string; value: string; good: boolean }) {
  return (
    <div className="flex justify-between gap-4">
      <dt>{label}</dt>
      <dd className={cn("font-bold", good ? "text-success-ink" : "text-accent-ink")}>
        {value}
      </dd>
    </div>
  );
}
