import type { Metadata } from "next";
import { getLocale, getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import type { AreaNode } from "@/features/auth/register-form";
import { TutorSearch } from "@/features/search/tutor-search";
import { getAreas } from "@/lib/catalog";

type Props = PageProps<"/[locale]/tutors/[area]">;

function find(areas: AreaNode[], slug: string): AreaNode | undefined {
  for (const area of areas) {
    const found = area.slug === slug ? area : find(area.children, slug);
    if (found) return found;
  }
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const [{ area: slug }, t, locale] = await Promise.all([
    params,
    getTranslations("search"),
    getLocale(),
  ]);
  const area = find(await getAreas(locale), slug);
  if (!area) return { title: t("meta") };
  return {
    title: t("titleIn", { area: area.name }),
    description: t("descriptionIn", { area: area.name }),
  };
}

export default function AreaTutorsPage({ params, searchParams }: Props) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
      <TutorSearch params={params} searchParams={searchParams} />
    </Suspense>
  );
}
