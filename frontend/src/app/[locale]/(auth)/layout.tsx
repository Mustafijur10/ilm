import { useTranslations } from "next-intl";
import { getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { Logo } from "@/components/logo";
import { LanguageSwitch } from "@/components/site/language-switch";
import { Link } from "@/i18n/navigation";
import { getSite } from "@/lib/site";
import { Texts } from "@/i18n/texts";

async function BrandPanel() {
  const [t, brand, { company }] = await Promise.all([
    getTranslations("auth.panel"),
    getTranslations("brand"),
    getSite(),
  ]);
  return (
    <aside className="hidden flex-1 basis-[420px] items-center justify-center bg-brand-dark px-12 py-14 text-white lg:flex">
      <div className="flex w-full max-w-[440px] flex-col gap-7">
        <Link href="/" aria-label={brand("home")} className="self-start">
          <Logo subtitle={brand("tagline")} onDark size={48} />
        </Link>
        <p className="text-[40px] leading-[1.15] font-extrabold tracking-[-0.02em]">
          {t.rich("headline", {
            mark: (text) => <span className="text-brand-amber">{text}</span>,
          })}
        </p>
        <ul className="flex flex-col gap-3.5 text-[15px] text-[#d4e2df]">
          {(["reviewed", "private", "noAdvance"] as const).map((key) => (
            <li key={key} className="flex items-center gap-3">
              <span
                aria-hidden="true"
                className="flex size-[30px] flex-none items-center justify-center rounded-[9px] bg-[#123a37] font-extrabold text-brand-mint"
              >
                ✓
              </span>
              {t(key)}
            </li>
          ))}
        </ul>
        <dl className="grid grid-cols-3 gap-2.5 text-center">
          {(["fee", "replacement", "levels"] as const).map((key) => (
            <div key={key} className="rounded-[14px] bg-[#123a37] px-2 py-3.5">
              <dt className="sr-only">{t(`${key}.label`)}</dt>
              <dd>
                <span className="block text-xl font-extrabold text-brand-amber">
                  {t(`${key}.value`)}
                </span>
                <span aria-hidden="true" className="mt-0.5 block text-xs text-[#a7bdb8]">
                  {t(`${key}.label`)}
                </span>
              </dd>
            </div>
          ))}
        </dl>
        <p className="text-sm leading-relaxed text-[#a7bdb8]">
          {t.rich("help", {
            hotline: company.hotline,
            link: (text) => (
              <Link href="/contact" className="font-bold text-brand-mint">
                {text}
              </Link>
            ),
          })}
        </p>
      </div>
    </aside>
  );
}

export default function AuthLayout({ children }: { children: ReactNode }) {
  const brand = useTranslations("brand");
  return (
    <Texts group="(auth)">
      <div className="flex min-h-screen">
        <BrandPanel />
        <div className="flex min-w-0 flex-[1.4] basis-[480px] flex-col bg-canvas px-4 py-5 sm:px-6">
          <div className="flex items-center justify-between lg:justify-end">
            <Link href="/" aria-label={brand("home")} className="lg:hidden">
              <Logo />
            </Link>
            <LanguageSwitch className="bg-surface" />
          </div>
          <main
            id="content"
            className="flex flex-1 items-center justify-center py-6"
          >
            <div className="flex w-full max-w-[460px] flex-col gap-5 rounded-3xl border border-line bg-surface p-6 sm:p-9">
              {children}
            </div>
          </main>
        </div>
      </div>
    </Texts>
  );
}
