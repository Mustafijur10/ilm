import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { StudentOverview } from "@/features/classes/student";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.overview");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="student" title={t("overview")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <StudentOverview />
      </Suspense>
    </GatedShell>
  );
}
