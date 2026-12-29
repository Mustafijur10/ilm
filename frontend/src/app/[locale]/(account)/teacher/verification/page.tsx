import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { getTranslations } from "next-intl/server";
import { GatedShell } from "@/components/shell/gated-shell";
import { Badge, Card, Skeleton } from "@/components/ui/display";
import { Notice } from "@/features/auth/parts";
import type { Verification } from "@/features/tutors/types";
import { VerificationLevels } from "@/features/tutors/verification-levels";
import { apiAsVisitor } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.verification");

async function Levels() {
  const [t, answer] = await Promise.all([
    getTranslations("verification"),
    apiAsVisitor<{ data: Verification[] }>("/tutor/verifications"),
  ]);
  if (!answer) return null;
  return (
    <>
      <Notice tone="info">{t("intro")}</Notice>
      <Card className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-[17px] font-extrabold">1. {t("levels.1.name")}</h2>
          <p className="mt-1 text-sm text-muted">{t("levels.1.text")}</p>
        </div>
        <Badge tone="success">{t("status.approved")}</Badge>
      </Card>
      <VerificationLevels verifications={answer.data} />
      <Card>
        <h2 className="text-[17px] font-extrabold">5. {t("levels.5.name")}</h2>
        <p className="mt-1 text-sm text-muted">{t("levels.5.text")}</p>
      </Card>
    </>
  );
}

export default function VerificationPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell area="tutor" waiting section={t("tutor")} title={t("verification")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Levels />
      </Suspense>
    </GatedShell>
  );
}
