import { useLocale, useTranslations } from "next-intl";
import { formatMoney } from "@/lib/format";
import type { Order } from "./types";

/** Price, discounts and total, in the summary and on the receipt. */
export function OrderLines({ order, totalLabel }: { order: Order; totalLabel?: string }) {
  const t = useTranslations("checkout");
  const locale = useLocale();
  const money = (minor: number) => formatMoney(minor, order.currency, locale);
  const lines = [
    { label: t("price"), value: order.price_minor, less: false },
    { label: t("discount", { code: order.coupon ?? "" }), value: order.discount_minor, less: true },
    { label: t("credit"), value: order.credit_minor, less: true },
  ];
  return (
    <dl className="flex flex-col gap-2 text-sm">
      {lines.map(
        ({ label, value, less }) =>
          (!less || value > 0) && (
            <div key={label} className="flex justify-between gap-3">
              <dt>{label}</dt>
              <dd className={less ? "text-success-ink" : undefined}>
                {less && "− "}
                {money(value)}
              </dd>
            </div>
          ),
      )}
      <div className="flex justify-between gap-3 border-t border-line pt-3 text-lg font-extrabold">
        <dt>{totalLabel ?? t("total")}</dt>
        <dd>{money(order.total_minor)}</dd>
      </div>
      {order.refunded_minor > 0 && (
        <div className="flex justify-between gap-3 text-success-ink">
          <dt>{t("result.refundedPart")}</dt>
          <dd>− {money(order.refunded_minor)}</dd>
        </div>
      )}
    </dl>
  );
}
