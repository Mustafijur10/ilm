import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { TeacherNumbers } from "@/features/classes/teacher";
import { ProfileSteps } from "@/features/tutors/parts";
import type { Profile } from "@/features/tutors/types";
import { apiAsVisitor } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.tutor");

async function Steps() {
  const answer = await apiAsVisitor<{ data: Profile }>("/tutor/profile");
  return answer && <ProfileSteps profile={answer.data} />;
}

export default function TeacherPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" section={t("tutor")} title={t("overview")}>
      <Suspense fallback={<Skeleton className="h-72" />}>
        <Steps />
      </Suspense>
      <Suspense fallback={<Skeleton className="h-72" />}>
        <TeacherNumbers />
      </Suspense>
    </GatedShell>
  );
}
