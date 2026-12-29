import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Refer } from "@/features/growth/refer";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.refer");

export default function Page() {
  const t = useTranslations("shell");
  return (
    <GatedShell area={["guardian", "tutor", "family", "student", "consultant"]} waiting title={t("refer")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Refer />
      </Suspense>
    </GatedShell>
  );
}
