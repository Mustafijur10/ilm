"use client";

import { useLocale, useTranslations } from "next-intl";
import { localeCookie } from "@/i18n/routing";
import { cn } from "@/lib/cn";

function switchTo(locale: string) {
  const { name, maxAge } = localeCookie;
  document.cookie = `${name}=${locale}; path=/; max-age=${maxAge}; samesite=lax`;
  // The address stays the same, so the page has to be loaded again.
  window.location.reload();
}

export function LanguageSwitch({ className }: { className?: string }) {
  const t = useTranslations("nav");
  const locale = useLocale();

  return (
    <button
      type="button"
      aria-label={t("switchLanguageLabel")}
      onClick={() => switchTo(locale === "bn" ? "en" : "bn")}
      className={cn(
        "min-h-11 rounded-[10px] bg-surface-2 px-3 text-sm font-semibold",
        className,
      )}
    >
      <span lang={locale === "bn" ? "en" : "bn"}>{t("switchLanguage")}</span>
    </button>
  );
}
