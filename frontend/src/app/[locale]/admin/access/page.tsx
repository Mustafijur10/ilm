import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminAccess } from "@/features/classes/access";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.access");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/access">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["manage_classes"]} section={t("operations")} title={t("access")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminAccess searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
