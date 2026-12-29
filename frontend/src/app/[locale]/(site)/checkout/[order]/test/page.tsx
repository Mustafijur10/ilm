import { notFound } from "next/navigation";
import { getLocale, getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { buttonClass } from "@/components/ui/button";
import { Card, Skeleton } from "@/components/ui/display";
import { loadOrder } from "@/features/checkout/load";
import { formatMoney } from "@/lib/format";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("checkout.test.title");

type Props = PageProps<"/[locale]/checkout/[order]/test">;

const RESULTS = { paid: "primary", failed: "danger", pending: "outline" } as const;

/** Only the API's test mode sends people here; in live mode these links do nothing. */
async function Practice({ params, searchParams }: Props) {
  const [order, { payment }, t, locale] = await Promise.all([
    loadOrder(params),
    searchParams,
    getTranslations("checkout.test"),
    getLocale(),
  ]);
  if (!/^[0-9a-f-]{36}$/.test(String(payment))) notFound();
  return (
    <>
      <h1 className="text-2xl font-extrabold">{t("title")}</h1>
      <p className="text-sm text-muted">{t("text")}</p>
      <p className="text-lg font-extrabold">
        {order.reference} · {formatMoney(order.total_minor, order.currency, locale)}
      </p>
      <div className="flex flex-wrap gap-2.5">
        {(["paid", "failed", "pending"] as const).map((result) => (
          <a
            key={result}
            href={`/api/v1/payments/${payment}/return?result=${result}`}
            className={buttonClass({ variant: RESULTS[result] })}
          >
            {t(result)}
          </a>
        ))}
      </div>
    </>
  );
}

export default function PracticePage(props: Props) {
  return (
    <div className="page-width pt-8 pb-20">
      <Card className="mx-auto flex max-w-[620px] flex-col gap-4 p-7">
        <Suspense fallback={<Skeleton className="h-48" />}>
          <Practice {...props} />
        </Suspense>
      </Card>
    </div>
  );
}
