import { getLocale } from "next-intl/server";
import { notFound } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { getPage, type PageContent } from "@/lib/content";
import { AboutView } from "./about-view";
import { ContactView } from "./contact-view";
import { HashScroll } from "./hash-scroll";
import { HomeView } from "./home-view";
import { PricingView } from "./pricing-view";
import { TextView } from "./text-view";

const DESIGNED = { home: HomeView, about: AboutView, pricing: PricingView, contact: ContactView };

/** Shows a page, whether visitors see it already or staff are only previewing it. */
export function PageView({ page }: { page: PageContent }) {
  const View = DESIGNED[page.slug as keyof typeof DESIGNED] ?? TextView;
  return (
    <>
      <View page={page} />
      <HashScroll />
    </>
  );
}

async function Loaded({ slug }: { slug: string | Promise<string> }) {
  await connection();
  const page = await getPage(await slug, await getLocale());
  if (!page) notFound();
  return <PageView page={page} />;
}

export function PublishedPage({ slug }: { slug: string | Promise<string> }) {
  return (
    <Suspense
      fallback={
        <>
          <div aria-busy="true" className="h-[420px] bg-brand-dark" />
          <Skeleton className="m-6 h-[600px]" />
        </>
      }
    >
      <Loaded slug={slug} />
    </Suspense>
  );
}
