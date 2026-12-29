import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { ClientFile } from "@/features/consultancy/expert";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.clientFile");

export default function Page({ params }: PageProps<"/[locale]/consultant/bookings/[id]">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="consultant" title={t("clientFile")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <ClientFile params={params} />
      </Suspense>
    </GatedShell>
  );
}
