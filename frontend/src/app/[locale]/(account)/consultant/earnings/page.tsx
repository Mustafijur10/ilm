import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Earnings } from "@/features/earnings/earnings";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.earnings");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="consultant" title={t("earnings")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Earnings />
      </Suspense>
    </GatedShell>
  );
}
