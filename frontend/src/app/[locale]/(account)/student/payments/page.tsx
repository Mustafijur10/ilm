import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Receipts } from "@/features/classes/student";
import { pageTitle } from "@/lib/page-title";
import { LEARNERS } from "@/lib/session";

export const generateMetadata = pageTitle("shell.receipts");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area={LEARNERS} waiting section={t("studentHome")} title={t("receipts")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Receipts />
      </Suspense>
    </GatedShell>
  );
}
