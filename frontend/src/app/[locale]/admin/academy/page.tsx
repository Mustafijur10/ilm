import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminAcademy } from "@/features/academy/admin";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.academyAdmin");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/academy">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_classes", "change_fees"]} section={t("operations")} title={t("academyAdmin")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminAcademy searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
