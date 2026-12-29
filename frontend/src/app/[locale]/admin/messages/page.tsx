import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { AdminMessages } from "@/features/safety/admin-messages";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.messages");

export default function Page({ searchParams }: PageProps<"/[locale]/admin/messages">) {
  const t = useTranslations("shell");
  return (
    <GatedShell area="admin" permission={["handle_reports"]} section={t("trust")} title={t("messages")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <AdminMessages searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
