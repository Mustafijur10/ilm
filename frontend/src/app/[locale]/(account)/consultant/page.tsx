import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { ConsultantOverview } from "@/features/consultancy/expert";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.overview");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="consultant" title={t("overview")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <ConsultantOverview />
      </Suspense>
    </GatedShell>
  );
}
