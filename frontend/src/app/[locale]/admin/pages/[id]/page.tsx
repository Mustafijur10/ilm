import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminPage } from "@/features/content/admin/admin-page";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.pages");

export default function Page({ params }: PageProps<"/[locale]/admin/pages/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["edit_pages"]} section={t("website")} title={t("pages")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminPage params={params} />
      </Suspense>
    </GatedShell>
  );
}
