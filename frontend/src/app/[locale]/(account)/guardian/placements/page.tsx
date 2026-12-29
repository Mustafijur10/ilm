import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { GuardianPlacements } from "@/features/placements/guardian-placements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.placements");

export default function PlacementsPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="guardian" section={t("guardian")} title={t("placements")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <GuardianPlacements />
      </Suspense>
    </GatedShell>
  );
}
