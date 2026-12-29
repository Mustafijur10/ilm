import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { GuardianRequirement } from "@/features/matching/guardian-requirements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.myRequirements");

export default function GuardianRequirementPage({
  params,
}: PageProps<"/[locale]/guardian/requirements/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="guardian" waiting section={t("guardian")} title={t("myRequirements")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <GuardianRequirement params={params} />
      </Suspense>
    </GatedShell>
  );
}
