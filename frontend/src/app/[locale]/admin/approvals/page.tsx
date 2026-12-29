import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Approvals } from "@/features/approvals/approvals";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.approvals");

export default function ApprovalsPage({
  searchParams,
}: PageProps<"/[locale]/admin/approvals">) {
  const t = useTranslations("shell");
  return (
    <GatedShell
      area="admin"
      permission={["approve_users"]}
      section={t("operations")}
      title={t("approvals")}
    >
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Approvals searchParams={searchParams} />
      </Suspense>
    </GatedShell>
  );
}
