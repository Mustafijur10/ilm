import type { Metadata } from "next";
import { getLocale } from "next-intl/server";
import { connection } from "next/server";
import { getPage } from "@/lib/content";

/** Title, description and share picture that staff set for a page. */
export async function pageMeta(slug: string, home = false): Promise<Metadata> {
  await connection();
  const page = await getPage(slug, await getLocale());
  if (!page) return { robots: { index: false } };
  const title = page.meta_title ?? page.title;
  const description = page.meta_description ?? page.intro ?? undefined;
  return {
    title: home ? { absolute: `ILM · ${title}` } : title,
    description,
    openGraph: {
      title,
      description,
      siteName: "ILM",
      type: "website",
      images: [page.share_image ?? "/share.png"],
    },
  };
}
