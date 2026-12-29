import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { ConsultancyPage } from "@/features/consultancy/public";

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("consult");
  return { title: t("meta"), description: t("hero.text") };
}

export default function Page({ searchParams }: PageProps<"/[locale]/consultancy">) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
      <ConsultancyPage searchParams={searchParams} />
    </Suspense>
  );
}
