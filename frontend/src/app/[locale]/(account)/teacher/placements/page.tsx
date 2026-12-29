import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { MyApplications } from "@/features/matching/tutor-jobs";
import { TutorPlacements } from "@/features/placements/tutor-placements";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.applications");

export default function PlacementsPage({ searchParams }: PageProps<"/[locale]/teacher/placements">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" section={t("tutor")} title={t("applications")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <TutorPlacements />
      </Suspense>
      <Suspense fallback={<Skeleton className="h-40" />}>
        <MyApplications searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
