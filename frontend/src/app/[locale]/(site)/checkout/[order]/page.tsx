import { redirect } from "next/navigation";
import { useTranslations } from "next-intl";
import { Suspense } from "react";
import { Card, Skeleton } from "@/components/ui/display";
import { CheckoutForm, CouponForm } from "@/features/checkout/checkout-form";
import { loadOrder } from "@/features/checkout/load";
import { OrderLines } from "@/features/checkout/order-lines";
import type { Order } from "@/features/checkout/types";
import { useWhen } from "@/features/classes/parts";
import { pageTitle } from "@/lib/page-title";
import { getSite } from "@/lib/site";

export const generateMetadata = pageTitle("checkout.meta");

type Props = PageProps<"/[locale]/checkout/[order]">;

function Summary({ order }: { order: Order }) {
  const t = useTranslations("checkout");
  const when = useWhen();
  return (
    <Card className="flex flex-col gap-3.5 p-6">
      <h2 className="text-[13px] font-extrabold text-muted">{t("summary")}</h2>
      <div>
        <p className="font-extrabold">{order.title}</p>
        {order.details && <p className="text-[13px] text-muted">{order.details}</p>}
      </div>
      <OrderLines order={order} />
      {order.allows_coupon && <CouponForm order={order} key={order.coupon} />}
      {(order.kind === "class_month" || order.kind === "consultation") && order.expires_at && (
        <p className="text-[13px] font-bold">
          {t(order.kind === "consultation" ? "untilTime" : "until", { time: when(order.expires_at) })}
        </p>
      )}
      <p className="rounded-xl bg-primary-soft px-3.5 py-3 text-[13px] text-primary-ink">
        {t(`promises.${order.kind}`)}
      </p>
    </Card>
  );
}

async function Checkout({ params }: Pick<Props, "params">) {
  const [order, { company }] = await Promise.all([loadOrder(params), getSite()]);
  if (order.status !== "pending" || order.payment?.status === "checking") {
    redirect(`/checkout/${order.reference}/result`);
  }
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
      <CheckoutForm order={order} hotline={company.hotline} />
      <Summary order={order} />
    </div>
  );
}

export default function CheckoutPage({ params }: Props) {
  const t = useTranslations("checkout");
  return (
    <div className="page-width flex flex-col gap-5 pt-7 pb-20">
      <p className="text-sm font-bold text-primary-ink">{t("secure")}</p>
      <Suspense fallback={<Skeleton className="h-[520px]" />}>
        <Checkout params={params} />
      </Suspense>
    </div>
  );
}
