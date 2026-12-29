import { defineRouting } from "next-intl/routing";

/** The header button stores the choice here for a year. */
export const localeCookie = { name: "ILM_LOCALE", maxAge: 60 * 60 * 24 * 365 };

export const routing = defineRouting({
  locales: ["bn", "en"],
  defaultLocale: "bn",
  // Addresses never contain a language: "/tutors" serves both.
  localePrefix: "never",
  localeCookie,
});

export type Locale = (typeof routing.locales)[number];
