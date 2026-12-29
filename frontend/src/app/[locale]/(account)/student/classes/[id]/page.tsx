import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { ClassRoom } from "@/features/classes/student";
import { pageTitle } from "@/lib/page-title";
import { LEARNERS } from "@/lib/session";

export const generateMetadata = pageTitle("shell.myClasses");

export default function Page(props: PageProps<"/[locale]/student/classes/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area={LEARNERS} waiting section={t("studentHome")} title={t("myClasses")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <ClassRoom params={props.params} />
      </Suspense>
    </GatedShell>
  );
}
