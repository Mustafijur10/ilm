"use client";

import { useLocale, useTranslations } from "next-intl";
import { usePathname, useRouter } from "@/i18n/navigation";
import { cn } from "@/lib/cn";

export function LanguageSwitch({ className }: { className?: string }) {
  const t = useTranslations("nav");
  const locale = useLocale();
  const pathname = usePathname();
  const router = useRouter();

  return (
    <button
      type="button"
      aria-label={t("switchLanguageLabel")}
      onClick={() =>
        // Keep filters and other query values when the language changes.
        router.replace(pathname + window.location.search, {
          locale: locale === "bn" ? "en" : "bn",
        })
      }
      className={cn(
        "min-h-11 rounded-[10px] bg-surface-2 px-3 text-sm font-semibold",
        className,
      )}
    >
      <span lang={locale === "bn" ? "en" : "bn"}>{t("switchLanguage")}</span>
    </button>
  );
}
