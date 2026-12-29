import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Button, buttonClass } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { Pager } from "@/components/ui/pager";
import { Notice } from "@/features/auth/parts";
import type {
  AboutOrder,
  Currency,
  Method,
  PaymentRow,
  PaymentStatus,
  RefundReason,
  RefundStatus,
} from "@/features/checkout/types";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import {
  CashForm,
  CouponCreate,
  CouponSwitch,
  DecideTransfer,
  RefundAction,
  StartRefundForm,
} from "./actions";
import { Payouts } from "./payouts";

const TABS = ["all", "checking", "refunds", "payouts", "gateways", "coupons"] as const;
const STATUSES = ["paid", "checking", "started", "failed"] as const;
const METHODS = ["bkash", "nagad", "card", "bank", "cash"] as const;

type Meta = { current_page: number; last_page: number };
type Raw = Record<string, string | string[] | undefined>;
type Overview = {
  data: PaymentRow[];
  meta: Meta;
  stats: {
    today_minor: number;
    today_count: number;
    success_percent: number | null;
    checking: number;
    refunds: number;
    refunds_to_send: number;
  };
};
type RefundRow = AboutOrder & {
  id: number;
  reference: string;
  amount_minor: number;
  currency: Currency;
  method: Method;
  reason: RefundReason;
  note: string | null;
  status: RefundStatus;
  created_at: string;
};
type Gateway = {
  method: Method;
  online: boolean;
  ready: boolean;
  test: boolean;
  amount_minor: number;
  fees_minor: number;
  waiting: number;
  last: { day: string; mismatches: number; to_check: string[] | null } | null;
};
type Coupon = {
  id: number;
  code: string;
  percent: number | null;
  amount_minor: number | null;
  max_uses: number | null;
  used: number;
  ends_at: string | null;
  is_active: boolean;
};

const PAYMENT_TONES: Record<PaymentStatus | "refunded", Tone> = {
  paid: "success",
  checking: "warning",
  started: "neutral",
  failed: "danger",
  expired: "neutral",
  refunded: "neutral",
};
const REFUND_TONES: Record<RefundStatus, Tone> = {
  open: "warning",
  approved: "info",
  sent: "success",
  declined: "danger",
};

async function tools() {
  const [t, methods, roles, format, locale] = await Promise.all([
    getTranslations("payments"),
    getTranslations("checkout.methods"),
    getTranslations("roles"),
    getFormatter(),
    getLocale(),
  ]);
  return {
    t,
    methods,
    locale,
    format,
    number: (value: number) => formatNumber(value, locale),
    money: (minor: number, currency: Currency = "BDT") => formatMoney(minor, currency, locale),
    time: (value: string) => format.dateTime(new Date(value), { dateStyle: "short", timeStyle: "short" }),
    payer: (row: AboutOrder) => (
      <>
        <b>{row.payer}</b>
        <div className="text-xs text-muted">{roles(row.payer_role)}</div>
      </>
    ),
    bought: (row: AboutOrder) => (
      <>
        <b>{row.title}</b>
        <div className="text-xs text-muted">{[row.order, row.details].filter(Boolean).join(" · ")}</div>
      </>
    ),
  };
}

function filtersOf(raw: Raw) {
  const query = new URLSearchParams();
  const status = STATUSES.find((item) => item === raw.status);
  const method = METHODS.find((item) => item === raw.method);
  if (status) query.set("status", status);
  if (method) query.set("method", method);
  if (typeof raw.search === "string" && raw.search.trim()) query.set("search", raw.search.trim().slice(0, 60));
  return query;
}

async function All({ list, query }: { list: Overview; query: URLSearchParams }) {
  const { t, methods, time, money, payer, bought } = await tools();
  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <form className="flex flex-wrap items-end gap-2.5" key={query.toString()}>
          <TextField label={t("search")} name="search" type="search" defaultValue={query.get("search") ?? ""} />
          <SelectField label={t("statusFilter")} name="status" defaultValue={query.get("status") ?? ""}>
            <option value="">{t("anyStatus")}</option>
            {STATUSES.map((status) => (
              <option key={status} value={status}>
                {t(`status.${status}`)}
              </option>
            ))}
          </SelectField>
          <SelectField label={t("method")} name="method" defaultValue={query.get("method") ?? ""}>
            <option value="">{t("anyMethod")}</option>
            {METHODS.map((method) => (
              <option key={method} value={method}>
                {methods(method)}
              </option>
            ))}
          </SelectField>
          <Button type="submit" variant="outline" className="min-h-12">
            {t("show")}
          </Button>
        </form>
        <a href={`/api/v1/admin/payments/export?${query}`} className={cn(buttonClass({ variant: "outline" }), "min-h-12")}>
          {t("export")}
        </a>
      </div>
      {list.data.length === 0 ? (
        <EmptyState title={t("empty")} />
      ) : (
        <DataTable
          caption={t("tabs.all")}
          rows={list.data}
          rowKey={(row) => row.key}
          columns={[
            { key: "time", header: t("columns.time"), cell: (row) => time(row.paid_at ?? row.created_at) },
            { key: "payer", header: t("columns.payer"), cell: payer },
            { key: "for", header: t("columns.for"), cell: bought },
            {
              key: "method",
              header: t("method"),
              cell: (row) => (
                <>
                  {methods(row.method)}
                  <div className="text-xs text-muted">{row.gateway_transaction ?? row.bank_reference}</div>
                </>
              ),
            },
            {
              key: "amount",
              header: t("columns.amount"),
              cell: (row) => <b className="whitespace-nowrap">{money(row.amount_minor, row.currency)}</b>,
            },
            {
              key: "status",
              header: t("columns.status"),
              cell: (row) => {
                const status = row.status === "paid" && row.order_status === "refunded" ? "refunded" : row.status;
                return <Badge tone={PAYMENT_TONES[status]}>{t(`status.${status}`)}</Badge>;
              },
            },
          ]}
        />
      )}
      <Pager
        current={list.meta.current_page}
        last={list.meta.last_page}
        href={(page) => `/admin/payments?${new URLSearchParams([...query, ["page", String(page)]])}`}
        labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
      />
    </>
  );
}

async function Checking() {
  const { t, format, money, payer, bought } = await tools();
  const list = await apiAsVisitor<{ data: PaymentRow[] }>("/admin/payments/checking");
  return (
    <>
      <Notice tone="info">{t("checkingNote")}</Notice>
      {!list?.data.length ? (
        <EmptyState title={t("empty")} />
      ) : (
        <DataTable
          caption={t("tabs.checking")}
          rows={list.data}
          rowKey={(row) => row.key}
          columns={[
            { key: "reference", header: t("columns.reference"), cell: (row) => <b>{row.bank_reference}</b> },
            { key: "payer", header: t("columns.payer"), cell: payer },
            { key: "for", header: t("columns.for"), cell: bought },
            { key: "amount", header: t("columns.amount"), cell: (row) => <b>{money(row.amount_minor, row.currency)}</b> },
            {
              key: "proof",
              header: t("columns.proof"),
              cell: (row) =>
                row.has_slip ? (
                  <a href={`/api/v1/admin/payments/${row.key}/slip`} target="_blank" className="font-bold text-primary-ink underline">
                    {t("slip")}
                  </a>
                ) : (
                  t("referenceOnly")
                ),
            },
            { key: "waiting", header: t("columns.waiting"), cell: (row) => format.relativeTime(new Date(row.created_at)) },
            { key: "action", header: t("columns.action"), cell: (row) => <DecideTransfer payment={row.key} /> },
          ]}
        />
      )}
      <div className="max-w-md">
        <CashForm />
      </div>
    </>
  );
}

async function Refunds({ page }: { page: number }) {
  const { t, methods, money, payer, bought } = await tools();
  const reasons = await getTranslations("checkout.refund.reasons");
  const list = await apiAsVisitor<{ data: RefundRow[]; meta: Meta }>(`/admin/refunds?page=${page}`);
  if (!list) return null;
  return (
    <>
      {list.data.length === 0 ? (
        <EmptyState title={t("empty")} />
      ) : (
        <DataTable
          caption={t("tabs.refunds")}
          rows={list.data}
          rowKey={(row) => String(row.id)}
          columns={[
            { key: "request", header: t("columns.request"), cell: (row) => <b>{row.reference}</b> },
            { key: "payer", header: t("columns.payer"), cell: payer },
            { key: "for", header: t("columns.for"), cell: bought },
            {
              key: "amount",
              header: t("columns.amount"),
              cell: (row) => (
                <>
                  <b>{money(row.amount_minor, row.currency)}</b>
                  <div className="text-xs text-muted">{methods(row.method)}</div>
                </>
              ),
            },
            {
              key: "reason",
              header: t("columns.reason"),
              cell: (row) => (
                <>
                  {reasons(row.reason)}
                  {row.note && <div className="text-xs text-muted">{row.note}</div>}
                </>
              ),
            },
            {
              key: "status",
              header: t("columns.status"),
              cell: (row) => <Badge tone={REFUND_TONES[row.status]}>{t(`refundStatus.${row.status}`)}</Badge>,
            },
            { key: "action", header: t("columns.action"), cell: (row) => <RefundAction refund={row} key={row.status} /> },
          ]}
        />
      )}
      <Pager
        current={list.meta.current_page}
        last={list.meta.last_page}
        href={(next) => `/admin/payments?tab=refunds&page=${next}`}
        labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
      />
      <div className="max-w-md">
        <StartRefundForm />
      </div>
    </>
  );
}

async function Gateways() {
  const { t, methods, format, money } = await tools();
  const list = await apiAsVisitor<{ data: Gateway[] }>("/admin/gateways");
  return (
    <>
      <p className="text-sm text-muted">{t("gateway.note")}</p>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {list?.data.map((gateway) => {
          const state = !gateway.online ? "manual" : !gateway.ready ? "missing" : gateway.test ? "test" : "ready";
          const last = gateway.last;
          const facts: [string, string][] = [
            [t("gateway.month"), money(gateway.amount_minor)],
            ...(gateway.online
              ? ([
                  [t("gateway.fee"), money(gateway.fees_minor)],
                  [
                    t("gateway.last"),
                    last
                      ? `${format.dateTime(new Date(last.day), { dateStyle: "medium", timeZone: "UTC" })} · ${
                          last.mismatches
                            ? t("gateway.toCheck", { count: last.mismatches, orders: last.to_check?.join(", ") ?? "" })
                            : t("gateway.matched")
                        }`
                      : t("gateway.never"),
                  ],
                ] satisfies [string, string][])
              : []),
          ];
          return (
            <Card key={gateway.method} className="flex flex-col gap-3">
              <div className="flex items-center justify-between gap-2">
                <h2 className="font-extrabold">{methods(gateway.method)}</h2>
                <Badge tone={state === "ready" ? "success" : state === "missing" ? "danger" : "warning"}>
                  {t(`gateway.${state}`)}
                </Badge>
              </div>
              <dl className="flex flex-col gap-2 text-sm">
                {facts.map(([name, value]) => (
                  <div key={name} className="flex justify-between gap-3">
                    <dt className="text-muted">{name}</dt>
                    <dd className="text-right font-bold">{value}</dd>
                  </div>
                ))}
              </dl>
              {gateway.waiting > 0 && (
                <p className="text-sm font-bold text-accent-ink">
                  {t("gateway.waiting", { count: gateway.waiting })}
                </p>
              )}
            </Card>
          );
        })}
      </div>
    </>
  );
}

async function Coupons() {
  const { t, format, number, money } = await tools();
  const list = await apiAsVisitor<{ data: Coupon[] }>("/admin/coupons");
  return (
    <>
      <CouponCreate />
      {!list?.data.length ? (
        <EmptyState title={t("empty")} />
      ) : (
        <DataTable
          caption={t("tabs.coupons")}
          rows={list.data}
          rowKey={(row) => String(row.id)}
          columns={[
            { key: "code", header: t("columns.code"), cell: (row) => <b>{row.code}</b> },
            {
              key: "value",
              header: t("columns.value"),
              cell: (row) => (row.percent === null ? money(row.amount_minor ?? 0) : `${number(row.percent)}%`),
            },
            {
              key: "used",
              header: t("columns.used"),
              cell: (row) => [row.used, row.max_uses].filter((item) => item !== null).map(number).join(" / "),
            },
            {
              key: "ends",
              header: t("columns.ends"),
              cell: (row) =>
                row.ends_at ? format.dateTime(new Date(row.ends_at), { dateStyle: "medium" }) : t("coupon.noEnd"),
            },
            {
              key: "status",
              header: t("columns.status"),
              cell: (row) => <CouponSwitch id={row.id} code={row.code} active={row.is_active} />,
            },
          ]}
        />
      )}
    </>
  );
}

export async function Payments({ searchParams }: { searchParams: Promise<Raw> }) {
  const raw = await searchParams;
  const tab = TABS.find((item) => item === raw.tab) ?? "all";
  const number = Number(raw.page);
  const page = Number.isInteger(number) && number > 0 && number < 100_000 ? number : 1;
  const query = filtersOf(raw);
  const [{ t, number: show, money }, list] = await Promise.all([
    tools(),
    apiAsVisitor<Overview>(
      `/admin/payments?${new URLSearchParams([...query, ["page", String(tab === "all" ? page : 1)]])}`,
    ),
  ]);
  if (!list) return null;
  const { stats } = list;
  const badge = { checking: stats.checking, refunds: stats.refunds + stats.refunds_to_send };

  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          label={t("stats.today")}
          value={money(stats.today_minor)}
          note={t("stats.count", { count: stats.today_count })}
        />
        <StatCard
          label={t("stats.success")}
          value={stats.success_percent === null ? "—" : `${show(stats.success_percent)}%`}
          note={t("stats.days")}
        />
        <StatCard label={t("stats.checking")} value={show(stats.checking)} note={t("stats.manual")} />
        <StatCard
          label={t("stats.refunds")}
          value={show(stats.refunds)}
          note={t("stats.toSend", { count: stats.refunds_to_send })}
        />
      </div>
      <nav
        aria-label={t("view")}
        className="flex max-w-full gap-1 self-start overflow-x-auto rounded-xl border border-line bg-surface p-1"
      >
        {TABS.map((item) => (
          <Link
            key={item}
            href={item === "all" ? "/admin/payments" : `/admin/payments?tab=${item}`}
            aria-current={item === tab ? "page" : undefined}
            className={cn(
              "flex min-h-10 items-center gap-1.5 rounded-[10px] px-4 text-sm font-bold whitespace-nowrap",
              item === tab ? "bg-primary text-on-primary" : "text-muted",
            )}
          >
            {t(`tabs.${item}`)}
            {(item === "checking" || item === "refunds") && badge[item] > 0 && ` ${show(badge[item])}`}
          </Link>
        ))}
      </nav>
      {tab === "all" && <All list={list} query={query} />}
      {tab === "checking" && <Checking />}
      {tab === "refunds" && <Refunds page={page} />}
      {tab === "payouts" && <Payouts batch={String(raw.batch ?? "")} />}
      {tab === "gateways" && <Gateways />}
      {tab === "coupons" && <Coupons />}
    </>
  );
}
