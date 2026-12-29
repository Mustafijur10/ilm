import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminPlacements } from "@/features/placements/admin-placements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.placementsAdmin");

export default function PlacementsPage({ searchParams }: PageProps<"/[locale]/admin/placements">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_placements"]} section={t("operations")} title={t("placementsAdmin")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminPlacements searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
