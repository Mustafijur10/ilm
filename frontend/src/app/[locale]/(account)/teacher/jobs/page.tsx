import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { JobBoard } from "@/features/matching/tutor-jobs";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.jobs");

export default function JobsPage({ searchParams }: PageProps<"/[locale]/teacher/jobs">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" section={t("tutor")} title={t("jobs")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <JobBoard searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
