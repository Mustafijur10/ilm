import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminClassroom } from "@/features/classes/admin";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.classesAdmin");

export default function Page({ params }: PageProps<"/[locale]/admin/classes/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_classes"]} section={t("operations")} title={t("classesAdmin")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminClassroom params={params} />
      </Suspense>
    </GatedShell>
  );
}
