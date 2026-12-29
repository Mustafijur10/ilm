import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { WeekSchedule } from "@/features/classes/week";
import { pageTitle } from "@/lib/page-title";


export const generateMetadata = pageTitle("shell.schedule");

export default function Page(props: PageProps<"/[locale]/teacher/schedule">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" title={t("schedule")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <WeekSchedule searchParams={props.searchParams} api="/teacher/schedule" page="/teacher/schedule" />
      </Suspense>
    </GatedShell>
  );
}
