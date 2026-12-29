import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminConsultancy } from "@/features/consultancy/admin";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.consultancyAdmin");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/consultancy">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_classes", "change_fees"]} section={t("operations")} title={t("consultancyAdmin")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminConsultancy searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
