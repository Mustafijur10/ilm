import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { TutorDues } from "@/features/placements/tutor-placements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.dues");

export default function DuesPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" section={t("tutor")} title={t("dues")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <TutorDues />
      </Suspense>
    </GatedShell>
  );
}
