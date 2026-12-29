import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { AcademyPage } from "@/features/academy/public";
import { TopBanner } from "@/features/content/site-banners";

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("academy");
  return { title: t("meta"), description: t("text") };
}

export default function Page() {
  return (
    <>
      <TopBanner place="academy" />
      <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
        <AcademyPage />
      </Suspense>
    </>
  );
}
