import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { MyConsultations } from "@/features/consultancy/client";
import { pageTitle } from "@/lib/page-title";
import { LEARNERS } from "@/lib/session";

export const generateMetadata = pageTitle("shell.consultations");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area={[...LEARNERS, "tutor"]} waiting title={t("consultations")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <MyConsultations />
      </Suspense>
    </GatedShell>
  );
}
