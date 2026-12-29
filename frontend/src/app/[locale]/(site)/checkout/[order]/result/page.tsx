import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import { Suspense, type ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Card, Skeleton } from "@/components/ui/display";
import { Notice } from "@/features/auth/parts";
import { loadOrder } from "@/features/checkout/load";
import { OrderLines } from "@/features/checkout/order-lines";
import { KeepChecking, PrintButton, RefundRequest } from "@/features/checkout/result-actions";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import { pageTitle } from "@/lib/page-title";
import { getSite } from "@/lib/site";

export const generateMetadata = pageTitle("checkout.result.meta");

type Props = PageProps<"/[locale]/checkout/[order]/result">;

const LOOK = {
  good: { sign: "✓", className: "bg-primary text-on-primary" },
  wait: { sign: "…", className: "bg-accent-soft text-accent-ink" },
  bad: { sign: "!", className: "bg-danger-soft text-danger-ink" },
};

function Head({ look, title, text }: { look: keyof typeof LOOK; title: string; text?: ReactNode }) {
  return (
    <div className="flex items-center gap-3.5">
      <span
        aria-hidden="true"
        className={cn(
          "flex size-14 flex-none items-center justify-center rounded-full text-2xl font-extrabold print:hidden",
          LOOK[look].className,
        )}
      >
        {LOOK[look].sign}
      </span>
      <div>
        <h1 className="text-[26px] leading-tight font-extrabold tracking-[-0.02em]">{title}</h1>
        {text && <p className="mt-1 text-sm text-muted">{text}</p>}
      </div>
    </div>
  );
}

async function Result({ params }: Pick<Props, "params">) {
  const order = await loadOrder(params);
  const [t, checkout, refunds, format, locale, { company }] = await Promise.all([
    getTranslations("checkout.result"),
    getTranslations("checkout"),
    getTranslations("checkout.refund"),
    getFormatter(),
    getLocale(),
    getSite(),
  ]);
  const { payment, refund } = order;
  const again = (
    <ButtonLink href={`/checkout/${order.reference}`} size="lg">
      {t("again")}
    </ButtonLink>
  );
  const refundNotice = refund && (
    <Notice tone={refund.status === "declined" ? "error" : "info"}>
      {refunds(`status.${refund.status}`, {
        amount: formatMoney(refund.amount_minor, order.currency, locale),
        answer: refund.answer ?? "",
      })}
    </Notice>
  );

  if (order.status === "paid" || order.status === "refunded") {
    const refunded = order.status === "refunded";
    return (
      <>
        <Head
          look="good"
          title={t(refunded ? "refunded" : "paid")}
          text={refunded ? undefined : t("paidText")}
        />
        {refundNotice}
        {order.login_sent && (
          <div className="flex flex-col items-start gap-3 rounded-2xl bg-primary-soft p-5 print:hidden">
            <h2 className="font-extrabold">{t("loginSent")}</h2>
            <p className="text-sm leading-relaxed">{t("loginSentText")}</p>
            <ButtonLink href="/set-password">{t("setPassword")}</ButtonLink>
          </div>
        )}
        <section className="flex flex-col gap-3 rounded-2xl border border-dashed border-line-strong p-5 text-sm">
          <div className="flex flex-wrap justify-between gap-2">
            <h2 className="font-extrabold">{t("receipt", { reference: order.reference })}</h2>
            <span className="text-muted">
              {order.paid_at &&
                format.dateTime(new Date(order.paid_at), { dateStyle: "medium", timeStyle: "short" })}
            </span>
          </div>
          <p>
            <b>{order.title}</b>
            {order.details && <span className="block text-muted">{order.details}</span>}
          </p>
          <p>
            {t("payer")}: <b>{order.payer}</b>
          </p>
          <OrderLines
            order={order}
            totalLabel={
              payment ? t("paidBy", { method: checkout(`methods.${payment.method}`) }) : undefined
            }
          />
          <p className="text-xs break-words text-muted">
            {payment?.gateway_transaction && `${t("transaction", { id: payment.gateway_transaction })} · `}
            {company.name}, {company.address} · {company.hotline}
          </p>
        </section>
        <div className="flex flex-wrap gap-2.5 print:hidden">
          {!order.login_sent && <ButtonLink href={order.next}>{t("next")}</ButtonLink>}
          <PrintButton />
          {!refunded && payment && refund?.status !== "open" && <RefundRequest order={order.reference} />}
        </div>
      </>
    );
  }
  if (payment?.status === "checking" || payment?.status === "started") {
    const bank = payment.status === "checking";
    return (
      <>
        <Head look="wait" title={t("checking")} text={t(bank ? "checkingBank" : "checkingOnline")} />
        <p className="text-sm">
          <b>{order.reference}</b> · {formatMoney(order.total_minor, order.currency, locale)}
        </p>
        {!bank && <KeepChecking />}
        <div className="flex flex-wrap gap-2.5">
          {!bank && order.status === "pending" && again}
          <ButtonLink href={order.next} variant="outline" size="lg">
            {t("next")}
          </ButtonLink>
        </div>
      </>
    );
  }
  if (order.status === "expired") {
    return (
      <>
        <Head look="bad" title={t("expired")} text={t("expiredText")} />
        {refundNotice}
        <ButtonLink href={order.next} className="self-start">
          {t("next")}
        </ButtonLink>
      </>
    );
  }
  if (!payment) redirect(`/checkout/${order.reference}`);
  return (
    <>
      <Head look="bad" title={t("failed")} text={t(`failures.${payment.failure ?? "declined"}`)} />
      <p className="text-sm">{t("tips")}</p>
      <div className="flex flex-wrap gap-2.5">
        {again}
        <ButtonLink href="/contact" variant="outline" size="lg">
          {t("support")}
        </ButtonLink>
      </div>
    </>
  );
}

export default function ResultPage({ params }: Props) {
  return (
    <div className="page-width pt-8 pb-20">
      <Card className="mx-auto flex max-w-[760px] flex-col gap-5 p-5 sm:p-8 print:border-0">
        <Suspense fallback={<Skeleton className="h-72" />}>
          <Result params={params} />
        </Suspense>
      </Card>
    </div>
  );
}
