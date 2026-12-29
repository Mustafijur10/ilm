import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import type { AreaNode } from "@/features/auth/register-form";
import { ProfileSteps } from "@/features/tutors/parts";
import {
  BasicsForm,
  ReferencesForm,
  ScheduleForm,
  SubjectsForm,
} from "@/features/tutors/profile-forms";
import type { Profile, SubjectOptions } from "@/features/tutors/types";
import { apiAsVisitor } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.myProfile");

async function ProfileEditor() {
  const [answer, subjects, areas] = await Promise.all([
    apiAsVisitor<{ data: Profile }>("/tutor/profile"),
    apiAsVisitor<{ data: SubjectOptions }>("/subjects"),
    apiAsVisitor<{ data: AreaNode[] }>("/areas"),
  ]);
  if (!answer || !subjects || !areas) return null;
  const profile = answer.data;
  return (
    <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
      <div className="flex min-w-0 flex-col gap-5">
        <BasicsForm profile={profile} />
        <SubjectsForm profile={profile} options={subjects.data} />
        <ScheduleForm profile={profile} cities={areas.data} />
        <ReferencesForm profile={profile} />
      </div>
      <div className="max-xl:order-first">
        <ProfileSteps profile={profile} />
      </div>
    </div>
  );
}

export default function ProfilePage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" waiting section={t("tutor")} title={t("myProfile")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <ProfileEditor />
      </Suspense>
    </GatedShell>
  );
}
