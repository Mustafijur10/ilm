import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { StudentSchedule } from "@/features/classes/student";
import { pageTitle } from "@/lib/page-title";
import { LEARNERS } from "@/lib/session";

export const generateMetadata = pageTitle("shell.schedule");

export default function Page(props: PageProps<"/[locale]/student/schedule">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area={LEARNERS} waiting section={t("studentHome")} title={t("schedule")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <StudentSchedule searchParams={props.searchParams} />
      </Suspense>
    </GatedShell>
  );
}
