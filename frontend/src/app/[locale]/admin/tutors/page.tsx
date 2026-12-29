import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { TutorList } from "@/features/tutors/tutor-list";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.tutors");

export default function TutorsPage({ searchParams }: PageProps<"/[locale]/admin/tutors">) {
  const t = useTranslations("shell");
  return (
    <GatedShell
      area="admin"
      permission={["verify_tutors"]}
      section={t("operations")}
      title={t("tutors")}
    >
      <Suspense fallback={<Skeleton className="h-96" />}>
        <TutorList searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
