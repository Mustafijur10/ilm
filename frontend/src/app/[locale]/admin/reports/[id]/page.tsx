import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminReport } from "@/features/safety/admin-report";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.reports");

export default function Page({ params }: PageProps<"/[locale]/admin/reports/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["handle_reports"]} section={t("trust")} title={t("reports")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminReport params={params} />
      </Suspense>
    </GatedShell>
  );
}
