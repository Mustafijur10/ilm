import { getLocale } from "next-intl/server";
import { Suspense } from "react";
import { Link } from "@/i18n/navigation";
import { getCurrentUser } from "@/lib/auth";
import { getBanners, type Banner, type Banners } from "@/lib/content";
import type { CurrentUser } from "@/lib/session";
import { BannerView } from "./banner";

/** Visitors and staff see every banner; people with an account only their own. */
export function bannersFor(list: Banner[], user: CurrentUser | null) {
  const known = user && ["guardian", "tutor", "family"].includes(user.role);
  return known
    ? list.filter(({ audience }) => audience === "everyone" || audience === user.role)
    : list;
}

async function load(place: Exclude<keyof Banners, "carousel">) {
  const user = await getCurrentUser();
  // A banner is never worth an error page.
  const banners = await getBanners(await getLocale()).catch(() => null);
  return bannersFor(banners?.[place] ?? [], user);
}

async function Bar() {
  const [banner] = await load("bar");
  if (!banner) return null;
  return (
    <div className="bg-brand text-white print:hidden">
      <p className="page-width flex flex-wrap items-center justify-center gap-x-3 py-2 text-center text-sm">
        <span>
          <b>{banner.title}</b> {banner.highlight} {banner.text}
        </span>
        {banner.primary_label && banner.primary_link && (
          <Link href={banner.primary_link} className="font-extrabold underline">
            {banner.primary_label}
          </Link>
        )}
      </p>
    </div>
  );
}

async function Top({ place }: { place: "tutors" | "academy" }) {
  const [banner] = await load(place);
  return banner ? (
    <div className="page-width pt-6">
      <BannerView banner={banner} />
    </div>
  ) : null;
}

export function AnnouncementBar() {
  return (
    <Suspense fallback={null}>
      <Bar />
    </Suspense>
  );
}

export function TopBanner(props: { place: "tutors" | "academy" }) {
  return (
    <Suspense fallback={null}>
      <Top {...props} />
    </Suspense>
  );
}
