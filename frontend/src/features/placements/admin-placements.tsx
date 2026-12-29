import { getLocale, getTranslations } from "next-intl/server";
import { Button, buttonClass } from "@/components/ui/button";
import { Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { TextField } from "@/components/ui/field";
import { Pager } from "@/components/ui/pager";
import type { FeeRules } from "@/features/settings/fees-forms";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { CheckIn, Contacts, DecideFee, EndPlacement, HideReview, Remind } from "./actions";
import { FeeBadge, PlacementBadge, Stars, useDay } from "./parts";
import type { FeePlacement } from "./types";

const TABS = ["all", "check", "reviews", "waiting", "due", "overdue", "settled"] as const;
const AGES = {
  "0-25": "bg-primary",
  "26-35": "bg-accent",
  "36-45": "bg-[#e8590c]",
  paused: "bg-danger",
} as const;
type Age = keyof typeof AGES;

type Row = FeePlacement & {
  fee_review: { reason: "not_paid" | "ended_early" | "lower_salary"; note: string | null } | null;
  review_hidden: boolean;
  checkins: {
    kind: "week_one" | "fee_call";
    outcome: "going_well" | "problem" | "no_answer" | "will_pay";
    note: string | null;
  }[];
  can_replace: boolean;
};

type Answer = {
  data: Row[];
  meta: { current_page: number; last_page: number };
  stats: {
    active: number;
    week_minor: number;
    week_count: number;
    overdue_minor: number;
    overdue_count: number;
    collected_minor: number;
    collected_percent: number | null;
    to_check: number;
    reviews: number;
  };
  ages: Record<Age, { amount_minor: number; count: number }>;
  rules: FeeRules;
};

function Day({ value }: { value: string }) {
  return useDay()(value);
}

export async function AdminPlacements({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const tab = TABS.find((item) => item === raw.tab) ?? "all";
  const search = typeof raw.search === "string" ? raw.search.trim().slice(0, 60) : "";
  const query = new URLSearchParams({ ...(tab !== "all" && { tab }), ...(search && { search }) });
  const page = /^\d{1,5}$/.test(String(raw.page)) ? String(raw.page) : "1";
  const [t, pay, locale, list] = await Promise.all([
    getTranslations("placements"),
    getTranslations("payments"),
    getLocale(),
    apiAsVisitor<Answer>(`/admin/placements?${new URLSearchParams([...query, ["page", page]])}`),
  ]);
  if (!list) return null;
  const { stats, ages, rules } = list;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const number = (value: number) => formatNumber(value, locale);
  const total = Object.values(ages).reduce((sum, { amount_minor }) => sum + amount_minor, 0);
  const waits: Partial<Record<(typeof TABS)[number], number>> = { check: stats.to_check, reviews: stats.reviews };

  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("active")} value={number(stats.active)} />
        <StatCard
          label={t("week")}
          value={money(stats.week_minor)}
          note={t("tuitions", { count: stats.week_count })}
        />
        <StatCard
          label={t("overdue")}
          value={money(stats.overdue_minor)}
          note={t("tuitions", { count: stats.overdue_count })}
        />
        <StatCard
          label={t("collected")}
          value={money(stats.collected_minor)}
          note={
            stats.collected_percent === null
              ? undefined
              : t("collectionRate", { percent: number(stats.collected_percent) })
          }
        />
      </div>
      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <Card className="flex flex-col gap-3.5">
          <h2 className="text-[17px] font-extrabold">{t("byAge")}</h2>
          {total > 0 && (
            <div aria-hidden="true" className="flex h-[18px] gap-0.5 overflow-hidden rounded-full">
              {(Object.keys(AGES) as Age[]).map((age) => (
                <div
                  key={age}
                  className={AGES[age]}
                  style={{ width: `${(100 * ages[age].amount_minor) / total}%` }}
                />
              ))}
            </div>
          )}
          <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {(Object.keys(AGES) as Age[]).map((age) => (
              <div key={age}>
                <dt className="flex items-center gap-1.5 text-xs font-semibold text-muted">
                  <span aria-hidden="true" className={cn("size-2.5 rounded-[3px]", AGES[age])} />
                  {t(`ages.${age}`)}
                </dt>
                <dd className="text-[17px] font-extrabold">{money(ages[age].amount_minor)}</dd>
                <dd className="text-xs text-muted">{t("tuitions", { count: ages[age].count })}</dd>
              </div>
            ))}
          </dl>
        </Card>
        <Card className="flex flex-col gap-2.5 text-sm">
          <h2 className="text-[17px] font-extrabold">{t("reminders")}</h2>
          <ul className="flex flex-col gap-1.5">
            {rules.reminder_days.map((day) => (
              <li key={day}>
                {t("dayN", { day: number(day) })} · {t("smsAndApp")}
              </li>
            ))}
            <li className="font-bold">
              {t("dayN", { day: number(rules.pause_days) })} · {t("pauses")}
            </li>
          </ul>
        </Card>
      </div>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <nav
          aria-label={t("view")}
          className="flex max-w-full gap-1 overflow-x-auto rounded-xl border border-line bg-surface p-1"
        >
          {TABS.map((item) => (
            <Link
              key={item}
              href={item === "all" ? "/admin/placements" : `/admin/placements?tab=${item}`}
              aria-current={item === tab ? "page" : undefined}
              className={cn(
                "flex min-h-10 items-center rounded-[10px] px-3.5 text-sm font-bold whitespace-nowrap",
                item === tab ? "bg-primary text-on-primary" : "text-muted",
              )}
            >
              {t(`tabs.${item}`)}
              {!!waits[item] && ` ${number(waits[item])}`}
            </Link>
          ))}
        </nav>
        <div className="flex flex-wrap items-end gap-2.5">
          <form className="flex items-end gap-2.5" key={search}>
            {tab !== "all" && <input type="hidden" name="tab" value={tab} />}
            <TextField label={t("search")} name="search" type="search" defaultValue={search} />
            <Button type="submit" variant="outline" className="min-h-12">
              {pay("show")}
            </Button>
          </form>
          <a
            href={`/api/v1/admin/placements/export?${query}`}
            className={cn(buttonClass({ variant: "outline" }), "min-h-12")}
          >
            {pay("export")}
          </a>
        </div>
      </div>
      {list.data.length === 0 ? (
        <EmptyState title={pay("empty")} />
      ) : (
        <DataTable
          caption={t(`tabs.${tab}`)}
          rows={list.data}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "placement",
              header: t("placement"),
              cell: (row) => (
                <>
                  <b>{row.reference}</b>
                  <div className="max-w-52 text-xs text-muted">{[row.title, row.area].filter(Boolean).join(" · ")}</div>
                </>
              ),
            },
            {
              key: "people",
              header: t("people"),
              cell: (row) => (
                <>
                  <b>{row.tutor.name}</b>
                  <div className="text-xs text-muted">{row.guardian}</div>
                  <Contacts placement={row.id} />
                </>
              ),
            },
            {
              key: "money",
              header: `${t("salaryShort")} / ${t("feeShort")}`,
              cell: (row) => (
                <>
                  {money(row.salary_minor)}
                  <div className="font-bold">{money(row.fee.amount_minor)}</div>
                </>
              ),
            },
            {
              key: "started",
              header: t("started"),
              cell: (row) => (
                <>
                  <Day value={row.starts_on} />
                  <div className="text-xs text-muted">{t("dayN", { day: number(row.day) })}</div>
                </>
              ),
            },
            {
              key: "status",
              header: t("statusShort"),
              cell: (row) => (
                <div className="flex max-w-64 flex-col items-start gap-1.5 text-xs">
                  <PlacementBadge status={row.status} />
                  {(row.status === "active" || row.status === "ended") && <FeeBadge item={row} />}
                  {row.fee_review && (
                    <p>
                      <b>{t(`feeReasons.${row.fee_review.reason}`)}</b> {row.fee_review.note}
                    </p>
                  )}
                  {row.checkins[0] && (
                    <p className="text-muted">
                      {t(`calls.${row.checkins[0].kind}`)}: {t(`outcomes.${row.checkins[0].outcome}`)}
                      {row.checkins[0].note && ` · ${row.checkins[0].note}`}
                    </p>
                  )}
                  {row.review && (
                    <p>
                      <Stars rating={row.review.rating} /> {row.review.comment}
                    </p>
                  )}
                </div>
              ),
            },
            {
              key: "action",
              header: t("action"),
              cell: (row) => (
                <div className="flex flex-col items-start gap-1.5">
                  {row.fee.reviewing && <DecideFee item={row} />}
                  {row.status === "active" && !row.checkins.some(({ kind }) => kind === "week_one") && row.day >= 5 && (
                    <CheckIn item={row} kind="week_one" />
                  )}
                  {["due", "overdue", "paused"].includes(row.fee.state) && !row.fee.reviewing && (
                    <>
                      <Remind item={row} />
                      <CheckIn item={row} kind="fee_call" />
                    </>
                  )}
                  {row.status === "active" && <EndPlacement item={row} who="admin" canReplace={row.can_replace} />}
                  {row.review && <HideReview item={row} hidden={row.review_hidden} />}
                </div>
              ),
            },
          ]}
        />
      )}
      <Pager
        current={list.meta.current_page}
        last={list.meta.last_page}
        href={(next) => `/admin/placements?${new URLSearchParams([...query, ["page", String(next)]])}`}
        labels={{ pages: pay("pages"), previous: pay("previous"), next: pay("next") }}
      />
    </>
  );
}
