"use client";

import { Suspense, useState } from "react";
import { useTranslations } from "next-intl";
import { Logo } from "@/components/logo";
import { ButtonLink } from "@/components/ui/button";
import { Icon } from "@/components/ui/icon";
import { Link, usePathname } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import { LanguageSwitch } from "./language-switch";

const LINKS = [
  { href: "/tutors", key: "tutors" },
  { href: "/classes", key: "classes" },
  { href: "/academy", key: "academy" },
  { href: "/consultancy", key: "consultancy" },
  { href: "/pricing", key: "pricing" },
  { href: "/become-a-tutor", key: "becomeTutor" },
  { href: "/about", key: "about" },
] as const;

type NavLinksProps = { className: string; onNavigate: () => void };

function Links({ className, onNavigate, pathname }: NavLinksProps & { pathname?: string }) {
  const t = useTranslations("nav");
  return LINKS.map(({ href, key }) => {
    const active = pathname === href || pathname?.startsWith(`${href}/`);
    return (
      <Link
        key={href}
        href={href}
        aria-current={active ? "page" : undefined}
        onClick={onNavigate}
        className={cn(
          "rounded-[10px] font-semibold",
          active ? "bg-primary-soft text-primary-ink" : "text-ink/85",
          className,
        )}
      >
        {t(key)}
      </Link>
    );
  });
}

function LinksHere(props: NavLinksProps) {
  return <Links {...props} pathname={usePathname()} />;
}

/** Pages made in advance, like tutor profiles, learn their address only in the browser. */
function NavLinks(props: NavLinksProps) {
  return (
    <Suspense fallback={<Links {...props} />}>
      <LinksHere {...props} />
    </Suspense>
  );
}

export function SiteHeader() {
  const t = useTranslations("nav");
  const brand = useTranslations("brand");
  const [open, setOpen] = useState(false);
  const links = (className: string) => (
    <NavLinks className={className} onNavigate={() => setOpen(false)} />
  );

  return (
    <header className="print:hidden border-b border-line bg-surface">
      <div className="page-width flex flex-wrap items-center gap-x-5 gap-y-3 xl:gap-x-6 py-3.5">
        <Link href="/" aria-label={brand("home")}>
          <Logo subtitle={brand("tagline")} />
        </Link>
        <nav
          aria-label={t("main")}
          className="hidden flex-1 flex-wrap gap-y-1 md:flex"
        >
          {links("px-2 py-2.5 text-sm whitespace-nowrap")}
        </nav>
        <div className="ml-auto flex items-center gap-2.5">
          <LanguageSwitch className="hidden md:block" />
          <Link
            href="/login"
            className="hidden px-3 py-2.5 text-[15px] font-bold md:block"
          >
            {t("login")}
          </Link>
          <ButtonLink href="/post-requirement">
            <span className="hidden md:inline">{t("post")}</span>
            <span className="md:hidden">{t("postShort")}</span>
          </ButtonLink>
          <button
            type="button"
            aria-label={open ? t("closeMenu") : t("openMenu")}
            aria-expanded={open}
            aria-controls="mobile-menu"
            onClick={() => setOpen(!open)}
            className="flex size-11 items-center justify-center rounded-xl border border-line-strong md:hidden"
          >
            <Icon name={open ? "close" : "menu"} size={22} />
          </button>
        </div>
      </div>
      <nav
        id="mobile-menu"
        aria-label={t("main")}
        hidden={!open}
        className="border-t border-line px-5 pt-2.5 pb-[18px] md:hidden"
      >
        <div className="flex flex-col gap-0.5">
          {links("px-3 py-[13px] text-base")}
        </div>
        <div className="mt-2.5 flex gap-2.5">
          <ButtonLink href="/login" variant="outline" className="flex-1">
            {t("login")}
          </ButtonLink>
          <ButtonLink href="/register" className="flex-1">
            {t("register")}
          </ButtonLink>
          <LanguageSwitch />
        </div>
      </nav>
    </header>
  );
}
