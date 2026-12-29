import { useTranslations } from "next-intl";
import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import type { Method } from "@/features/checkout/types";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { PayoutAccountForm, type PayoutAccount } from "./payout-account-form";

export type PayoutStatus = "scheduled" | "held" | "approved" | "sent";

const TONES: Record<PayoutStatus, Tone> = { scheduled: "info", held: "danger", approved: "info", sent: "success" };

export function PayoutBadge({ status }: { status: PayoutStatus }) {
  const t = useTranslations("earnings.status");
  return <Badge tone={TONES[status]}>{t(status)}</Badge>;
}

type Data = {
  waiting_minor: number;
  payout_day: number;
  months: { month: string; net_minor: number; fee_minor: number }[];
  payouts: {
    id: number;
    reference: string;
    day: string;
    amount_minor: number;
    status: PayoutStatus;
    hold_reason: string | null;
    method: Method | null;
    number: string | null;
  }[];
  account: PayoutAccount | null;
};

/** For teachers and consultants. */
export async function Earnings() {
  const [t, methods, format, locale, answer] = await Promise.all([
    getTranslations("earnings"),
    getTranslations("checkout.methods"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: Data }>("/earnings"),
  ]);
  if (!answer) return null;
  const { data } = answer;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const day = (value: string, options: "medium" | "long" = "medium") =>
    format.dateTime(new Date(value), { dateStyle: options, timeZone: "UTC" });
  const month = (value: string) =>
    format.dateTime(new Date(`${value}-01`), { month: "long", year: "numeric", timeZone: "UTC" });
  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2">
        <StatCard
          label={t("waiting")}
          value={money(data.waiting_minor)}
          note={t("next", { day: formatNumber(data.payout_day, locale) })}
        />
        <StatCard
          label={t("thisMonth")}
          value={money(data.months[0]?.net_minor ?? 0)}
          note={data.months[0] ? month(data.months[0].month) : undefined}
        />
      </div>
      {data.waiting_minor > 0 && !data.account && (
        <p className="rounded-[18px] bg-accent-soft p-5 text-sm font-bold text-accent-ink">{t("noAccount")}</p>
      )}
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="flex min-w-0 flex-col gap-5">
          <h2 className="text-[17px] font-extrabold">{t("months")}</h2>
          {data.months.length ? (
            <DataTable
              caption={t("months")}
              rows={data.months}
              rowKey={(row) => row.month}
              columns={[
                { key: "month", header: t("columns.month"), cell: (row) => <b>{month(row.month)}</b> },
                { key: "paid", header: t("columns.paid"), cell: (row) => money(row.net_minor + row.fee_minor) },
                { key: "fee", header: t("columns.fee"), cell: (row) => money(row.fee_minor) },
                { key: "yours", header: t("columns.yours"), cell: (row) => <b>{money(row.net_minor)}</b> },
              ]}
            />
          ) : (
            <EmptyState title={t("empty")} />
          )}
          <h2 className="text-[17px] font-extrabold">{t("payouts")}</h2>
          {data.payouts.length ? (
            <DataTable
              caption={t("payouts")}
              rows={data.payouts}
              rowKey={(row) => String(row.id)}
              columns={[
                {
                  key: "day",
                  header: t("columns.day"),
                  cell: (row) => (
                    <>
                      <b>{day(row.day)}</b>
                      <span className="block text-[13px] text-muted">{row.reference}</span>
                    </>
                  ),
                },
                { key: "amount", header: t("columns.amount"), cell: (row) => money(row.amount_minor) },
                {
                  key: "to",
                  header: t("columns.to"),
                  cell: (row) => (row.method ? `${methods(row.method)} ${row.number}` : "—"),
                },
                {
                  key: "status",
                  header: t("columns.status"),
                  cell: (row) => (
                    <>
                      <PayoutBadge status={row.status} />
                      {row.hold_reason && <span className="block text-[13px] text-muted">{row.hold_reason}</span>}
                    </>
                  ),
                },
              ]}
            />
          ) : (
            <p className="text-sm text-muted">{t("noPayouts")}</p>
          )}
        </div>
        <Card>
          <h2 className="mb-4 text-[17px] font-extrabold">{t("account")}</h2>
          <PayoutAccountForm account={data.account} key={data.account?.updated_at} />
        </Card>
      </div>
    </>
  );
}
