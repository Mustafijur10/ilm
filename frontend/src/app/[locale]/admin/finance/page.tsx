import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Finance } from "@/features/growth/finance";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.finance");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/finance">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["approve_payouts"]} section={t("money")} title={t("finance")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Finance searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
