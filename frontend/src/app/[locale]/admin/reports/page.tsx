import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminReports } from "@/features/safety/admin-reports";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.reports");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/reports">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["handle_reports"]} section={t("trust")} title={t("reports")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminReports searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
