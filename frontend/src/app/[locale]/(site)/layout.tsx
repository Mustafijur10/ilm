import { useTranslations } from "next-intl";
import type { ReactNode } from "react";
import { SiteFooter } from "@/components/site/site-footer";
import { SiteHeader } from "@/components/site/site-header";
import { AnnouncementBar } from "@/features/content/site-banners";
import { Texts } from "@/i18n/texts";

export default function SiteLayout({ children }: { children: ReactNode }) {
  const t = useTranslations("nav");
  return (
    <Texts group="(site)">
      <div className="flex min-h-screen flex-col">
        <a
          href="#content"
          className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-surface focus:p-3 focus:font-bold"
        >
          {t("skip")}
        </a>
        <AnnouncementBar />
        <SiteHeader />
        <main id="content" className="flex-1">
          {children}
        </main>
        <SiteFooter />
      </div>
    </Texts>
  );
}
