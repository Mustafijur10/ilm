import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { GuardianRequirements } from "@/features/matching/guardian-requirements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.overview");

export default function GuardianPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="guardian" waiting section={t("guardian")} title={t("overview")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <GuardianRequirements />
      </Suspense>
    </GatedShell>
  );
}
