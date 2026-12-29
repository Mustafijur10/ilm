import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminClasses } from "@/features/classes/admin";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.classesAdmin");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/classes">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_classes", "approve_payouts"]} section={t("operations")} title={t("classesAdmin")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminClasses searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
