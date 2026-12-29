import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { DataTable, EmptyState } from "@/components/ui/display";
import { PayoutBadge, type PayoutStatus } from "@/features/earnings/earnings";
import type { Method } from "@/features/checkout/types";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import type { Role } from "@/lib/session";
import { ApproveBatch, BatchSent, PayoutActions } from "./payout-actions";

type Data = {
  payout_day: number;
  batch: number | null;
  batches: { id: number; day: string; approved_at: string | null; people: number; amount_minor: number }[];
  payouts: {
    id: number;
    reference: string;
    name: string;
    role: Role;
    amount_minor: number;
    status: PayoutStatus;
    hold_reason: string | null;
    method: Method | null;
    bank_name: string | null;
    number: string | null;
    account_changed_at: string | null;
  }[];
};

export async function Payouts({ batch }: { batch: string }) {
  const [t, methods, roles, format, locale, answer] = await Promise.all([
    getTranslations("payouts"),
    getTranslations("checkout.methods"),
    getTranslations("roles"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: Data }>(`/admin/payouts${/^\d{1,12}$/.test(batch) ? `?batch=${batch}` : ""}`),
  ]);
  if (!answer) return null;
  const { data } = answer;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const day = (value: string) => format.dateTime(new Date(value), { dateStyle: "medium", timeZone: "UTC" });
  const note = t("note", { day: formatNumber(data.payout_day, locale) });
  if (data.batch === null) return <EmptyState title={t("empty")} text={note} />;
  const count = (status: PayoutStatus) => data.payouts.filter((row) => row.status === status).length;
  const ready = data.payouts.filter((row) => row.status === "scheduled" && row.method).length;
  return (
    <>
      <p className="text-sm text-muted">{note}</p>
      <nav aria-label={t("batches")} className="flex gap-2 overflow-x-auto pb-1">
        {data.batches.map((row) => (
          <Link
            key={row.id}
            href={`/admin/payments?tab=payouts&batch=${row.id}`}
            aria-current={row.id === data.batch ? "page" : undefined}
            className={cn(
              "flex-none rounded-2xl border px-4 py-3 text-sm",
              row.id === data.batch ? "border-primary bg-primary-soft text-primary-ink" : "border-line bg-surface",
            )}
          >
            <b className="block">{day(row.day)}</b>
            {t("people", { count: row.people })} · {money(row.amount_minor)}
          </Link>
        ))}
      </nav>
      <div className="flex flex-wrap items-start gap-2.5">
        {ready > 0 && <ApproveBatch id={data.batch} count={ready} />}
        {count("approved") > 0 && (
          <>
            <a
              href={`/api/v1/admin/payout-batches/${data.batch}/file`}
              className="inline-flex min-h-11 items-center rounded-xl border border-line-strong bg-surface px-4 text-sm font-bold"
            >
              {t("file")}
            </a>
            <BatchSent id={data.batch} count={count("approved")} />
          </>
        )}
      </div>
      {data.payouts.length ? (
        <DataTable
          caption={t("title")}
          rows={data.payouts}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "who",
              header: t("columns.who"),
              cell: (row) => (
                <>
                  <b>{row.name}</b>
                  <span className="block text-[13px] text-muted">
                    {roles(row.role)} · {row.reference}
                  </span>
                </>
              ),
            },
            { key: "amount", header: t("columns.amount"), cell: (row) => <b>{money(row.amount_minor)}</b> },
            {
              key: "to",
              header: t("columns.to"),
              cell: (row) =>
                row.method ? (
                  <>
                    {methods(row.method)} {row.number}
                    {row.bank_name && <span className="block text-[13px] text-muted">{row.bank_name}</span>}
                    {row.account_changed_at && (
                      <span className="block text-[13px] text-muted">
                        {t("changed", { day: format.dateTime(new Date(row.account_changed_at), { dateStyle: "medium" }) })}
                      </span>
                    )}
                  </>
                ) : (
                  <span className="font-bold text-danger">{t("missing")}</span>
                ),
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
            {
              key: "action",
              header: t("columns.action"),
              cell: (row) => <PayoutActions id={row.id} name={row.name} status={row.status} key={row.status} />,
            },
          ]}
        />
      ) : (
        <EmptyState title={t("nobody")} />
      )}
    </>
  );
}
