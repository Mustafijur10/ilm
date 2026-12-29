import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminItems } from "@/features/content/admin/admin-items";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.pages");

export default function Page({ params }: PageProps<"/[locale]/admin/content/[kind]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["edit_pages"]} section={t("website")} title={t("pages")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminItems params={params} />
      </Suspense>
    </GatedShell>
  );
}
