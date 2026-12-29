import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Button, ButtonLink, buttonClass } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import type { Method, OrderKind } from "@/features/checkout/types";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { AddExpense, PrintButton, VoidExpense } from "./finance-actions";
import { ShareBars } from "./share-bars";
import { COSTS, INCOME, type Category, type Channel, type Costs, type Income } from "./types";

type Totals = { revenue: number; cost: number; profit: number };
type Owed = { count: number; amount_minor: number };
type Report = Totals & {
  month: string;
  first_month: string;
  income: Income;
  costs: Costs;
  before: Totals;
  receivable: Owed & { collection_percent: number | null };
  refunds: Owed;
  collected: { method: Method; amount_minor: number }[];
  payouts: { teachers: Owed; consultants: Owed; day: number };
};
const TYPES = ["payment", "refund", "payout", "expense"] as const;
type Move = {
  id: number;
  at: string;
  type: (typeof TYPES)[number] | "expense_void";
  detail: string | null;
  reference: string | null;
  who: string | null;
  method: Method | null;
  amount_minor: number;
  currency: "BDT" | "USD" | "GBP" | "AED";
};
type Expense = {
  id: number;
  reference: string;
  day: string;
  category: Category;
  channel: Channel | null;
  note: string;
  amount_minor: number;
  method: Method;
  voided: boolean;
  may_void: boolean;
};
type Raw = Record<string, string | string[] | undefined>;

const TABS = ["report", "transactions", "expenses"] as const;

async function tools() {
  const [t, format, locale] = await Promise.all([getTranslations("finance"), getFormatter(), getLocale()]);
  return {
    t,
    number: (value: number) => formatNumber(value, locale),
    money: (minor: number, currency: Move["currency"] = "BDT") => formatMoney(minor, currency, locale),
    month: (value: string) =>
      format.dateTime(new Date(`${value}-01`), { month: "long", year: "numeric", timeZone: "UTC" }),
    day: (value: string) => format.dateTime(new Date(value), { dateStyle: "medium", timeZone: "UTC" }),
    time: (value: string) => format.dateTime(new Date(value), { dateStyle: "medium", timeStyle: "short" }),
  };
}

/** All months from the first booking until this one, the latest first. */
function monthsSince(first: string, last: string) {
  const months: string[] = [];
  for (const day = new Date(`${last}-01`); ; day.setUTCMonth(day.getUTCMonth() - 1)) {
    months.push(day.toISOString().slice(0, 7));
    if (months.at(-1)! <= first) return months;
  }
}

export async function Finance({ searchParams }: { searchParams: Promise<Raw> }) {
  const raw = await searchParams;
  const tab = TABS.find((item) => item === raw.tab) ?? "report";
  const asked = /^20\d\d-(0[1-9]|1[0-2])$/.test(String(raw.month)) ? `?month=${raw.month}` : "";
  const [{ t, month: monthName }, now, answer] = await Promise.all([
    tools(),
    apiAsVisitor<{ data: Report }>("/admin/finance"),
    apiAsVisitor<{ data: Report }>(`/admin/finance${asked}`).catch(() => null),
  ]);
  if (!now) return null;
  const report = (answer ?? now).data;
  const { month } = report;
  const months = monthsSince(now.data.first_month, now.data.month);
  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3 print:hidden">
        <LinkTabs
          label={t("view")}
          current={tab}
          tabs={TABS.map((id) => ({ id, href: `/admin/finance?tab=${id}&month=${month}`, label: t(`tabs.${id}`) }))}
        />
        <form className="flex items-end gap-2.5" key={month}>
          <input type="hidden" name="tab" value={tab} />
          <SelectField label={t("month")} name="month" defaultValue={month}>
            {months.map((item) => (
              <option key={item} value={item}>
                {monthName(item)}
              </option>
            ))}
          </SelectField>
          <Button type="submit" variant="outline" className="min-h-12">
            {t("show")}
          </Button>
        </form>
      </div>
      {tab === "report" && <Overview report={report} />}
      {tab === "transactions" && <Transactions month={month} raw={raw} />}
      {tab === "expenses" && <Expenses month={month} />}
    </>
  );
}

async function Overview({ report }: { report: Report }) {
  const { t, number, money, month } = await tools();
  const methods = await getTranslations("checkout.methods");
  const growth =
    report.before.revenue > 0
      ? Math.round((100 * (report.revenue - report.before.revenue)) / report.before.revenue)
      : null;
  const line = "flex justify-between gap-4 border-t border-line py-2.5 text-sm";
  const owed = (["teachers", "consultants"] as const).filter((kind) => report.payouts[kind].count > 0);
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4 print:hidden">
        <StatCard
          label={t("revenue")}
          value={money(report.revenue)}
          note={
            growth === null
              ? undefined
              : t("growth", { percent: `${growth < 0 ? "−" : "+"}${number(Math.abs(growth))}` })
          }
        />
        <StatCard
          label={t("profit")}
          value={money(report.profit)}
          note={
            report.revenue > 0
              ? t("margin", { percent: number(Math.round((100 * report.profit) / report.revenue)) })
              : undefined
          }
        />
        <StatCard
          label={t("receivable")}
          value={money(report.receivable.amount_minor)}
          note={[
            t("receivableNote", { count: report.receivable.count }),
            report.receivable.collection_percent !== null &&
              t("collection", { percent: number(report.receivable.collection_percent) }),
          ]
            .filter(Boolean)
            .join(" · ")}
        />
        <StatCard
          label={t("refunds")}
          value={money(report.refunds.amount_minor)}
          note={t("refundsNote", { count: report.refunds.count })}
        />
      </div>
      <div className="grid items-start gap-5 lg:grid-cols-[1.2fr_1fr]">
        <Card className="print:border-0">
          <div className="mb-3 flex items-start justify-between gap-3">
            <div>
              <h2 className="text-[17px] font-extrabold">{t("statement")}</h2>
              <p className="text-[13px] text-muted">
                <span className="hidden print:inline">ILM · </span>
                {month(report.month)}
              </p>
            </div>
            <PrintButton label={t("print")} />
          </div>
          <dl>
            <div className={cn(line, "font-extrabold")}>
              <dt>{t("revenue")}</dt>
              <dd>{money(report.revenue)}</dd>
            </div>
            {INCOME.map((name) => (
              <div key={name} className={line}>
                <dt className="pl-3.5">{t(`income.${name}`)}</dt>
                <dd className="whitespace-nowrap">{money(report.income[name])}</dd>
              </div>
            ))}
            <div className={cn(line, "font-extrabold")}>
              <dt>{t("cost")}</dt>
              <dd className="whitespace-nowrap">{money(-report.cost)}</dd>
            </div>
            {COSTS.map((name) => (
              <div key={name} className={line}>
                <dt className="pl-3.5">{t(`costs.${name}`)}</dt>
                <dd className="whitespace-nowrap">{money(report.costs[name])}</dd>
              </div>
            ))}
            <div className="flex justify-between gap-4 border-t-2 border-ink pt-3 text-base font-extrabold">
              <dt>{t("profit")}</dt>
              <dd className={cn("whitespace-nowrap", report.profit < 0 ? "text-danger-ink" : "text-success-ink")}>
                {money(report.profit)}
              </dd>
            </div>
          </dl>
          <p className="mt-4 text-xs text-muted">{t("statementNote")}</p>
        </Card>
        <div className="flex flex-col gap-5 print:hidden">
          <Card>
            <h2 className="mb-3.5 text-[17px] font-extrabold">{t("collected")}</h2>
            {report.collected.length === 0 ? (
              <p className="text-sm text-muted">{t("nothingCollected")}</p>
            ) : (
              <ShareBars
                rows={report.collected.map(({ method, amount_minor }) => ({
                  key: method,
                  label: methods(method),
                  minor: amount_minor,
                }))}
              />
            )}
          </Card>
          <Card className="flex flex-col gap-3">
            <div>
              <h2 className="text-[17px] font-extrabold">{t("payouts")}</h2>
              <p className="text-[13px] text-muted">{t("payoutsDay", { day: number(report.payouts.day) })}</p>
            </div>
            {owed.length === 0 && <p className="text-sm text-muted">{t("noPayouts")}</p>}
            {owed.map((kind) => (
              <p key={kind} className="flex justify-between gap-3 text-sm">
                <span>{t(`owed.${kind}`, { count: report.payouts[kind].count })}</span>
                <b>{money(report.payouts[kind].amount_minor)}</b>
              </p>
            ))}
            <ButtonLink href="/admin/payments?tab=payouts" variant="outline" className="self-start">
              {t("review")}
            </ButtonLink>
          </Card>
        </div>
      </div>
    </>
  );
}

async function Transactions({ month, raw }: { month: string; raw: Raw }) {
  const { t, money, time } = await tools();
  const [methods, kinds] = await Promise.all([getTranslations("checkout.methods"), getTranslations("finance.kinds")]);
  const type = TYPES.find((item) => item === raw.type);
  const page = /^[1-9]\d{0,5}$/.test(String(raw.page)) ? String(raw.page) : "1";
  const query = new URLSearchParams({ month, ...(type && { type }) });
  const list = await apiAsVisitor<{ data: Move[]; meta: { current_page: number; last_page: number } }>(
    `/admin/finance/transactions?${query}&page=${page}`,
  );
  if (!list) return null;
  const href = (changes: Record<string, string>) =>
    `/admin/finance?${new URLSearchParams({ tab: "transactions", month, ...changes })}`;
  function detail(row: Move) {
    if (!row.detail) return null;
    return row.type.startsWith("expense") ? t(`categories.${row.detail as Category}`) : kinds(row.detail as OrderKind);
  }
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <LinkTabs
          label={t("type")}
          current={type ?? "all"}
          tabs={[
            { id: "all", href: href({}), label: t("types.all") },
            ...TYPES.map((id) => ({ id, href: href({ type: id }), label: t(`types.${id}`) })),
          ]}
        />
        <a href={`/api/v1/admin/finance/export?${query}`} className={buttonClass({ variant: "outline" })}>
          {t("export")}
        </a>
      </div>
      {list.data.length === 0 ? (
        <EmptyState title={t("noMoves")} />
      ) : (
        <DataTable
          caption={t("tabs.transactions")}
          rows={list.data}
          rowKey={({ id }) => String(id)}
          columns={[
            { key: "at", header: t("columns.date"), cell: (row) => <span className="whitespace-nowrap">{time(row.at)}</span> },
            { key: "reference", header: t("columns.reference"), cell: (row) => <b className="whitespace-nowrap">{row.reference ?? "—"}</b> },
            { key: "who", header: t("columns.who"), cell: (row) => row.who ?? "—" },
            {
              key: "type",
              header: t("columns.type"),
              cell: (row) => (
                <>
                  {t(`types.${row.type}`)}
                  {row.detail && <div className="text-xs text-muted">{detail(row)}</div>}
                </>
              ),
            },
            { key: "method", header: t("method"), cell: (row) => (row.method ? methods(row.method) : "—") },
            {
              key: "amount",
              header: t("columns.amount"),
              cell: (row) => (
                <b className={cn("whitespace-nowrap", row.amount_minor < 0 ? "text-danger-ink" : "text-success-ink")}>
                  {row.amount_minor > 0 && "+ "}
                  {money(row.amount_minor, row.currency)}
                </b>
              ),
            },
          ]}
        />
      )}
      <Pager
        current={list.meta.current_page}
        last={list.meta.last_page}
        href={(to) => href({ ...(type && { type }), page: String(to) })}
        labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
      />
    </>
  );
}

async function Expenses({ month }: { month: string }) {
  const { t, money, day } = await tools();
  const [methods, channels, list] = await Promise.all([
    getTranslations("checkout.methods"),
    getTranslations("marketing.channel"),
    apiAsVisitor<{ data: Expense[]; earliest_day: string; today: string }>(`/admin/finance/expenses?month=${month}`),
  ]);
  if (!list) return null;
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-2xl text-sm text-muted">{t("expensesNote")}</p>
        <AddExpense today={list.today} earliest={list.earliest_day} />
      </div>
      {list.data.length === 0 ? (
        <EmptyState title={t("noExpenses")} />
      ) : (
        <DataTable
          caption={t("tabs.expenses")}
          rows={list.data}
          rowKey={({ id }) => String(id)}
          columns={[
            { key: "day", header: t("day"), cell: (row) => <span className="whitespace-nowrap">{day(row.day)}</span> },
            { key: "reference", header: t("columns.reference"), cell: (row) => <b className="whitespace-nowrap">{row.reference}</b> },
            {
              key: "category",
              header: t("category"),
              cell: (row) => (
                <>
                  {t(`categories.${row.category}`)}
                  {row.channel && <div className="text-xs text-muted">{channels(row.channel)}</div>}
                </>
              ),
            },
            { key: "note", header: t("note"), cell: (row) => row.note },
            { key: "method", header: t("method"), cell: (row) => methods(row.method) },
            {
              key: "amount",
              header: t("columns.amount"),
              cell: (row) => <b className={cn("whitespace-nowrap", row.voided && "text-muted line-through")}>{money(row.amount_minor)}</b>,
            },
            {
              key: "action",
              header: t("columns.action"),
              cell: (row) =>
                row.voided ? (
                  <Badge>{t("voided")}</Badge>
                ) : (
                  row.may_void && <VoidExpense id={row.id} reference={row.reference} />
                ),
            },
          ]}
        />
      )}
    </>
  );
}
