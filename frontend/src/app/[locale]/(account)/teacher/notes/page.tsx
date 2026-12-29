import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Notes } from "@/features/classes/notes";
import { pageTitle } from "@/lib/page-title";


export const generateMetadata = pageTitle("shell.notes");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" title={t("notes")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Notes teacher />
      </Suspense>
    </GatedShell>
  );
}
