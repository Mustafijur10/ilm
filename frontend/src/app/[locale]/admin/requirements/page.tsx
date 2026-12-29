import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { RequirementsBoard } from "@/features/matching/admin-board";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.requirements");

export default function RequirementsPage({ searchParams }: PageProps<"/[locale]/admin/requirements">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_placements"]} section={t("operations")} title={t("requirements")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <RequirementsBoard searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
