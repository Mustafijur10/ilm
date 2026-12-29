import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { StudentProfile } from "@/features/classes/student-work";
import { pageTitle } from "@/lib/page-title";


export const generateMetadata = pageTitle("shell.studentProfile");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="student" title={t("studentProfile")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <StudentProfile />
      </Suspense>
    </GatedShell>
  );
}
