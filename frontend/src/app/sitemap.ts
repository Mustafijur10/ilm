import type { MetadataRoute } from "next";
import { connection } from "next/server";
import type { AreaNode } from "@/features/auth/register-form";
import { getAreas } from "@/lib/catalog";
import { getPages } from "@/lib/content";
import { API_URL, timeLimit } from "@/lib/api-server";

const SITE_URL = process.env.SITE_URL ?? "http://localhost:3000";
const MOST_PAGES = 100;

async function slugsOf(list: "tutors" | "classrooms"): Promise<string[]> {
  const slugs: string[] = [];
  for (let page = 1, last = 1; page <= Math.min(last, MOST_PAGES); page++) {
    const response = await fetch(`${API_URL}/api/v1/${list}?page=${page}`, {
      headers: { Accept: "application/json" },
      signal: timeLimit(10),
    });
    if (!response.ok) break;
    const answer = (await response.json()) as {
      data: { slug: string }[];
      meta: { last_page: number };
    };
    slugs.push(...answer.data.map(({ slug }) => slug));
    last = answer.meta.last_page;
  }
  return slugs;
}

const liveAreas = (areas: AreaNode[]): AreaNode[] =>
  areas.flatMap((area) => [...(area.is_live ? [area] : []), ...liveAreas(area.children)]);

/** Every page that search engines may show. */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  await connection();
  const [pages, areas, tutors, classrooms] = await Promise.all([
    getPages("en"),
    getAreas("en"),
    slugsOf("tutors"),
    slugsOf("classrooms"),
  ]);
  const plain = ["/tutors", "/classes", "/academy", "/consultancy", "/teach/open-classroom", "/become-a-tutor", "/post-requirement", "/report"];
  return [
    ...pages.map(({ slug, kind, published_at }) => ({
      url: `${SITE_URL}${slug === "home" ? "" : kind === "custom" ? `/pages/${slug}` : `/${slug}`}`,
      lastModified: published_at,
    })),
    ...[
      ...plain,
      ...liveAreas(areas).map(({ slug }) => `/tutors/${slug}`),
      ...tutors.map((slug) => `/tutor/${slug}`),
      ...classrooms.map((slug) => `/classes/${slug}`),
    ].map((path) => ({ url: SITE_URL + path })),
  ];
}
