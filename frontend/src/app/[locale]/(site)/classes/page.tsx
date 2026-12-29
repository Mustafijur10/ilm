import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { BrowseClasses } from "@/features/classes/browse";

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("classes");
  return { title: t("meta"), description: t("metaText"), openGraph: { images: ["/share.png"] } };
}

export default function ClassesPage({ searchParams }: PageProps<"/[locale]/classes">) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
      <BrowseClasses searchParams={searchParams} />
    </Suspense>
  );
}
