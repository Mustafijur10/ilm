import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { TeacherClassroom } from "@/features/classes/teacher";
import { pageTitle } from "@/lib/page-title";


export const generateMetadata = pageTitle("shell.classrooms");

export default function Page(props: PageProps<"/[locale]/teacher/classrooms/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" title={t("classrooms")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <TeacherClassroom params={props.params} />
      </Suspense>
    </GatedShell>
  );
}
