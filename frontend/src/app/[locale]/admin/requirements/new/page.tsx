import { getLocale } from "next-intl/server";
import { connection } from "next/server";
import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { PhoneRequirementForm } from "@/features/matching/admin-actions";
import { getAreas, getSubjects } from "@/lib/catalog";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("board.phoneTitle");

async function Form() {
  await connection();
  const locale = await getLocale();
  const [cities, options] = await Promise.all([getAreas(locale), getSubjects(locale)]);
  return <PhoneRequirementForm cities={cities} options={options} />;
}

export default function NewRequirementPage() {
  const t = useTranslations();
  return (
    <GatedShell
      area="admin"
      permission={["manage_placements"]}
      section={t("shell.requirements")}
      title={t("board.phoneTitle")}
    >
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Form />
      </Suspense>
    </GatedShell>
  );
}
