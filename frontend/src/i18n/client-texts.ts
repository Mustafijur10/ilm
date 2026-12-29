/**
 * The texts that forms, menus and other interactive parts need in the browser,
 * for every folder of src/app/[locale]. Texts of other parts stay on the
 * server, which keeps pages small on phones. `tests/texts.spec.ts` follows the
 * imports and tells what is missing here.
 */
export const EVERYWHERE = ["brand", "errors", "nav", "problem", "ui"] as const;

export const CLIENT_TEXTS = {
  "(site)": ["auth", "carousel", "contactPage", "pricingPage.calculator", "waitlist"],
  "(site)/academy": ["academy.converter", "academy.form", "academy.session", "academy.status"],
  "(site)/checkout": ["checkout", "settings"],
  "(site)/classes": ["auth", "classes", "placements", "settings", "waitlist"],
  "(site)/consultancy": ["consult", "settings"],
  "(site)/post-requirement": ["auth", "profile.slots", "requirement"],
  "(site)/report": ["report"],
  "(site)/teach": ["classes.open"],
  "(site)/tutor": ["settings"],
  "(site)/tutors": ["auth", "search", "settings", "waitlist"],
  "(auth)": ["auth", "profile.slots", "requirement"],
  "(account)": [
    "academy", "assisted", "auth", "checkout.methods", "classes", "consult", "consultant", "contact", "earnings", "family", "guardian",
    "jobs", "placements", "profile", "requirement", "settings", "shell", "verification",
  ],
  admin: [
    "academy", "academyAdmin", "access", "adminBanners", "adminClasses", "adminContent", "adminMessages", "adminPages", "adminReports",
    "approvals", "auth", "board", "catalog", "checkout.methods", "classes", "consult.papers", "consultAdmin", "earnings", "finance",
    "guardian", "marketing", "payments", "payouts", "placements", "profile", "requirement", "reviewReasons", "roles", "settings", "shell",
    "tutors", "verification",
  ],
  "design-system": ["shell"],
  notifications: ["myData", "notifications", "shell"],
  refer: ["marketing", "roles", "shell"],
  room: ["consult.room", "room"],
} as const;

export type TextGroup = keyof typeof CLIENT_TEXTS;
