import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";

/** Usage: export const generateMetadata = pageTitle("auth.login.title"); */
export function pageTitle(key: Parameters<Awaited<ReturnType<typeof getTranslations>>>[0]) {
  return async (): Promise<Metadata> => {
    const t = await getTranslations();
    return { title: t(key) };
  };
}
