import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Marketing } from "@/features/growth/marketing";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.marketing");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["edit_pages"]} section={t("website")} title={t("marketing")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Marketing />
      </Suspense>
    </GatedShell>
  );
}
