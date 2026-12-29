import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { TeacherStudents } from "@/features/classes/teacher";
import { pageTitle } from "@/lib/page-title";


export const generateMetadata = pageTitle("shell.students");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" title={t("students")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <TeacherStudents />
      </Suspense>
    </GatedShell>
  );
}
