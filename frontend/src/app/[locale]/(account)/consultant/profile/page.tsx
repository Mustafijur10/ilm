import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { ConsultantProfile } from "@/features/consultancy/expert";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.myProfile");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="consultant" title={t("myProfile")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <ConsultantProfile />
      </Suspense>
    </GatedShell>
  );
}
