import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { TopBanner } from "@/features/content/site-banners";
import { TutorSearch } from "@/features/search/tutor-search";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("search.meta");

export default function TutorsPage({ searchParams }: PageProps<"/[locale]/tutors">) {
  return (
    <>
      <TopBanner place="tutors" />
      <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
        <TutorSearch searchParams={searchParams} />
      </Suspense>
    </>
  );
}
