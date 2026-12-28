import { defineRouting } from "next-intl/routing";

export const routing = defineRouting({
  locales: ["bn", "en"],
  defaultLocale: "bn",
  // Bangla lives at "/", English at "/en".
  localePrefix: "as-needed",
  // Everyone starts in Bangla; the header button switches language.
  localeDetection: false,
});

export type Locale = (typeof routing.locales)[number];
