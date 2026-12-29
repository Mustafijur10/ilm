import path from "node:path";
import { AxeBuilder } from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";
import { artisan, logIn, logInAsAdmin, setLanguage } from "./helpers";

/** Set SHOTS to a folder to keep a picture of every page. */
const SHOTS = process.env.SHOTS;
const WIDTHS = { phone: 390, tablet: 820, desktop: 1280 };

type World = {
  phones: Record<"guardian" | "tutor" | "student" | "family" | "consultant", string>;
  open: number;
  job: number;
  tutor: string;
  classroom: number;
  classSlug: string;
  assignment: number;
  test: number;
  lesson: number;
  seat: number;
  booking: number;
  expert: string;
  report: number;
  unpaid: string;
  paid: string;
};
let world: World;

test.describe.configure({ mode: "parallel" });

test.beforeAll(() => {
  const file = path.resolve("tests/world.php").replaceAll("\\", "/");
  const printed = artisan(`require '${file}';`);
  world = JSON.parse(printed.slice(printed.indexOf('{"phones"')));
});

async function open(browser: Browser, baseURL: string, locale: "bn" | "en") {
  const context = await browser.newContext({ baseURL, reducedMotion: "reduce" });
  const page = await context.newPage();
  await setLanguage(page, locale, baseURL);
  return page;
}

/** Opens each page in one language at three widths and collects everything that is wrong. */
async function check(page: Page, group: string, locale: "bn" | "en", paths: string[]) {
  const wrong: string[] = [];
  let current = "";
  page.on("pageerror", (error) => wrong.push(`${current}: ${error.message}`));
  page.on("console", (message) => {
    // Missing texts and React problems are written to the console.
    if (message.type() === "error" && !/favicon|Failed to load resource/.test(message.text())) {
      wrong.push(`${current}: ${message.text().slice(0, 300)}`);
    }
  });
  page.on("response", (response) => {
    if (response.status() >= 500) wrong.push(`${current}: ${response.status()} ${response.url()}`);
  });

  for (const path of paths) {
    current = path;
    await page.setViewportSize({ width: WIDTHS.desktop, height: 900 });
    await page.goto(path, { waitUntil: "load" });
    await expect(page.locator("[aria-busy=true]:visible, .animate-pulse:visible")).toHaveCount(0);
    await page.locator("h1:visible").first().waitFor({ timeout: 5000 }).catch(() => undefined);
    if (new URL(page.url()).pathname !== new URL(path, page.url()).pathname) wrong.push(`${path}: went to ${page.url()}`);
    if ((await page.locator("h1:visible").count()) !== 1) wrong.push(`${path}: ${await page.locator("h1:visible").count()} main headings`);
    expect(await page.locator("html").getAttribute("lang")).toBe(locale);

    for (const [name, width] of Object.entries(WIDTHS)) {
      await page.setViewportSize({ width, height: 900 });
      const extra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (extra > 0) wrong.push(`${path}: ${extra}px too wide on ${name}`);
      if (SHOTS) {
        const file = `${group}${path.replace(/[^a-z0-9]+/gi, "_")}-${locale}-${name}.jpg`;
        await page.screenshot({ path: `${SHOTS}/${file}`, fullPage: true, type: "jpeg", quality: 70 });
      }
      if (name === "tablet") continue;
      const { violations } = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
      for (const { id, nodes } of violations) {
        wrong.push(`${path} (${name}): ${id} ${nodes.slice(0, 3).map((node) => `${node.target.join(" ")} ${node.any[0]?.message ?? ""}`).join(" | ")}`);
      }
    }
  }
  expect(wrong).toEqual([]);
}

for (const locale of ["bn", "en"] as const) {
  test(`website, first half, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const page = await open(browser, baseURL!, locale);
    await check(page, "site", locale, [
      "/", "/tutors", "/tutors/mirpur", `/tutor/${world.tutor}`, "/become-a-tutor", "/post-requirement", "/classes",
      `/classes/${world.classSlug}`, `/classes/${world.classSlug}/join`, "/teach/open-classroom", "/academy", "/consultancy", `/consultancy?expert=${world.expert}`,
    ]);
  });

  test(`website, second half, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const page = await open(browser, baseURL!, locale);
    await check(page, "site", locale, [
      "/about", "/contact", "/pricing", "/report", "/privacy", "/terms", "/refund-policy", "/code-of-conduct", "/login", "/admin/login",
      "/register", "/register?as=consultant", "/forgot-password", "/no-such-page",
    ]);
  });

  test(`guardian, student, family and consultant, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const people = {
      guardian: ["/guardian", "/guardian/placements", `/guardian/requirements/${world.open}`, "/refer", "/notifications"],
      student: [
        "/student", "/student/classes", `/student/classes/${world.seat}`, `/student/assignments/${world.assignment}?enrolment=${world.seat}`,
        `/student/tests/${world.test}?enrolment=${world.seat}`, "/student/schedule", "/student/notes", "/student/payments", "/student/profile",
        "/consultations", `/room/class/${world.lesson}?enrolment=${world.seat}`, `/room/consult/${world.booking}`,
      ],
      family: ["/family", "/family/plan"],
      consultant: ["/consultant", "/consultant/profile", "/consultant/earnings", `/consultant/bookings/${world.booking}`],
    };
    for (const [role, paths] of Object.entries(people)) {
      const page = await open(browser, baseURL!, "en");
      await page.goto("/login");
      await logIn(page, world.phones[role as keyof World["phones"]]);
      await expect(page).toHaveURL(`/${role}`);
      await setLanguage(page, locale, baseURL!);
      await check(page, role, locale, paths);
      await page.context().close();
    }
  });

  test(`tutor, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const page = await open(browser, baseURL!, "en");
    await page.goto("/login");
    await logIn(page, world.phones.tutor);
    await expect(page).toHaveURL("/teacher");
    await setLanguage(page, locale, baseURL!);
    await check(page, "tutor", locale, [
      "/teacher", "/teacher/jobs", `/teacher/jobs/${world.job}`, "/teacher/placements", "/teacher/dues", "/teacher/classrooms", "/teacher/classrooms/new",
      `/teacher/classrooms/${world.classroom}`, `/teacher/classrooms/${world.classroom}/edit`, `/teacher/assignments/${world.assignment}`, `/teacher/tests/${world.test}`,
      "/teacher/students", "/teacher/schedule", "/teacher/notes", "/teacher/academy", "/teacher/earnings", "/teacher/profile", "/teacher/verification",
      `/checkout/${world.unpaid}`, `/checkout/${world.paid}/result`, "/refer",
    ]);
  });

  test(`staff, people and lessons, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const page = await open(browser, baseURL!, "en");
    await logInAsAdmin(page);
    await setLanguage(page, locale, baseURL!);
    await check(page, "admin", locale, [
      "/admin", "/admin/approvals", "/admin/tutors", "/admin/requirements", `/admin/requirements?job=${world.open}`, "/admin/requirements/new",
      "/admin/placements", "/admin/classes", "/admin/classes?tab=classrooms", "/admin/classes?tab=revenue", "/admin/classes?tab=refunds", "/admin/classes?tab=rules",
      `/admin/classes/${world.classroom}`, "/admin/academy", "/admin/academy?tab=students", "/admin/academy?tab=plans", "/admin/consultancy",
      "/admin/consultancy?tab=consultants", "/admin/consultancy?tab=categories", "/admin/consultancy?tab=cases", "/admin/consultancy?tab=rules",
      "/admin/access?tab=action", "/admin/access?tab=accounts", "/admin/access?tab=messages",
    ]);
  });

  test(`staff, money and website, ${locale}`, async ({ browser, baseURL }) => {
    test.setTimeout(480_000);
    const page = await open(browser, baseURL!, "en");
    await logInAsAdmin(page);
    await setLanguage(page, locale, baseURL!);
    await check(page, "admin", locale, [
      "/admin/payments", "/admin/payments?tab=checking", "/admin/payments?tab=refunds", "/admin/payments?tab=payouts", "/admin/finance",
      "/admin/finance?tab=transactions", "/admin/finance?tab=expenses", "/admin/marketing", "/admin/reports", `/admin/reports/${world.report}`,
      "/admin/messages", "/admin/banners", "/admin/pages", "/admin/pages/1", "/admin/content/faq", "/admin/content/team", "/admin/catalog", "/admin/settings",
    ]);
  });
}
