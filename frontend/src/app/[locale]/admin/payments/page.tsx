import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Payments } from "@/features/payments/payments";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.payments");

export default function PaymentsPage({ searchParams }: PageProps<"/[locale]/admin/payments">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["approve_payouts"]} section={t("money")} title={t("payments")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Payments searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
