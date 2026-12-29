import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import { API_URL, timeLimit } from "@/lib/api-server";

export type Section = { block: string | null; title: string | null; text: string | null };

export type PageContent = {
  slug: string;
  kind: "built_in" | "policy" | "custom";
  title: string;
  intro: string | null;
  meta_title: string | null;
  meta_description: string | null;
  share_image: string | null;
  sections: Section[];
  published_at: string | null;
};

export type PageLink = {
  slug: string;
  kind: PageContent["kind"];
  in_footer: boolean;
  published_at: string;
  title: string;
};

export type Faq = { id: number; group: string; question: string; answer: string };
export type Member = { id: number; image_url: string | null; name: string; role: string };
export type Milestone = {
  id: number;
  group: "done" | "planned";
  date: string;
  title: string;
  text: string;
};

export type BannerForm = "search" | "tutor" | "trial";
export type Banner = {
  id: number;
  audience: "everyone" | "guardian" | "tutor" | "family";
  primary_link: string | null;
  secondary_link: string | null;
  primary_style: "primary" | "accent" | "dark";
  form: BannerForm | null;
  overlay: string;
  image_url: string | null;
  image_mobile_url: string | null;
} & Record<
  "badge" | "title" | "highlight" | "text" | "primary_label" | "secondary_label",
  string | null
>;
export type Carousel = {
  autoplay: boolean;
  arrows: boolean;
  dots: boolean;
  pause_on_hover: boolean;
  seconds: number;
};
export type Banners = Record<"home" | "tutors" | "academy" | "bar", Banner[]> & {
  carousel: Carousel;
};

export type PublicPricing = {
  slabs: { up_to_minor: number | null; rate_percent: number; cap_minor: number | null }[];
  rules: { trusted_discount_points: number; due_days: number; replacement_days: number };
  matching_hours: number;
  packages: {
    slug: string;
    group: "matching" | "academy";
    price_minor: number;
    currency: "BDT" | "USD";
    classes_per_month: number | null;
    name: string;
  }[];
};

/**
 * What visitors may read, kept for a minute. Callers first wait for the visitor
 * (a cookie, or `connection()`), because the API does not run during a build.
 */
async function read<T>(path: string, language: string): Promise<T | null> {
  "use cache";
  cacheTag("content");
  cacheLife({ stale: 60, revalidate: 60, expire: 3_600 });
  const response = await fetch(`${API_URL}/api/v1${path}`, {
    headers: { Accept: "application/json", "Accept-Language": language },
    signal: timeLimit(10),
  });
  if (response.status === 404) return null;
  if (!response.ok) throw new Error(`API answered ${response.status} for ${path}`);
  return ((await response.json()) as { data: T }).data;
}

export const getPage = async (slug: string, language: string) =>
  /^[a-z0-9-]{1,80}$/.test(slug) ? read<PageContent>(`/pages/${slug}`, language) : null;

export const getPages = async (language: string) =>
  (await read<PageLink[]>("/pages", language)) ?? [];

export const getItems = async <T>(kind: "faq" | "team" | "milestone", language: string) =>
  (await read<T[]>(`/content/${kind}`, language)) ?? [];

export const getBanners = (language: string) => read<Banners>("/banners", language);

export const getPricing = (language: string) => read<PublicPricing>("/pricing", language);
