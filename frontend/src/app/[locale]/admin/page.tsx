import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Dashboard } from "@/features/dashboard/dashboard";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.dashboard");

export default function AdminPage({ searchParams }: PageProps<"/[locale]/admin">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" section={t("overview")} title={t("dashboard")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Dashboard searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
