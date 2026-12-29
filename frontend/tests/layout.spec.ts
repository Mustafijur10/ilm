import { expect, test } from "@playwright/test";
import { expectNoSidewaysScroll, setLanguage } from "./helpers";

const WIDTHS = { phone: 390, tablet: 900, desktop: 1440 };

test("Bangla is the default and the language can be switched", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/");
  await expect(page.locator("html")).toHaveAttribute("lang", "bn");
  await page.getByRole("button", { name: "ভাষা ইংরেজিতে বদলান" }).click();
  await expect(page).toHaveURL("/");
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
  await expect(page.getByRole("link", { name: "Find tutors" }).first()).toBeVisible();

  // The choice is remembered on the next page.
  await page.goto("/tutors");
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
});

test("old addresses with a language move to the plain address", async ({ page }) => {
  await page.goto("/en/tutors?city=dhaka");
  await expect(page).toHaveURL("/tutors?city=dhaka");
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
});

test("the phone menu opens and closes", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/");
  const link = page.locator("#mobile-menu").getByRole("link", { name: "Pricing" });
  await expect(link).toBeHidden();
  await page.getByRole("button", { name: "Open menu" }).click();
  await expect(link).toBeVisible();
  await page.getByRole("button", { name: "Close menu" }).click();
  await expect(link).toBeHidden();
});

test("unknown pages show the translated not found page", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  const response = await page.goto("/no-such-page");
  expect(response?.status()).toBe(404);
  await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();
});

test("the admin theme is remembered", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.goto("/design-system/admin");
  await page.getByRole("button", { name: "Switch to dark theme" }).click();
  await expect(page.locator("[data-theme]")).toHaveAttribute("data-theme", "dark");
  await page.reload();
  await expect(page.locator("[data-theme]")).toHaveAttribute("data-theme", "dark");
});

test("the dashboard drawer opens on phones and closes with Escape", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/design-system/admin");
  await page.getByRole("button", { name: "Open menu" }).click();
  const drawer = page.getByRole("dialog", { name: "Dashboard menu" });
  await expect(drawer).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(drawer).toBeHidden();
});

test("the code input accepts typing, Bangla digits and backspace", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.goto("/design-system/account");
  const box = (n: number) => page.getByLabel(`Digit ${n} of 6`);
  await box(1).pressSequentially("1");
  await box(2).pressSequentially("২");
  await expect(box(2)).toHaveValue("2");
  await expect(box(3)).toBeFocused();
  await page.keyboard.press("Backspace");
  await expect(box(2)).toHaveValue("");
  await expect(box(1)).toHaveValue("1");
});

for (const [name, width] of Object.entries(WIDTHS)) {
  test(`no page scrolls sideways on ${name}`, async ({ page, baseURL }) => {
    await page.setViewportSize({ width, height: 900 });
    for (const locale of ["bn", "en"] as const) {
      await setLanguage(page, locale, baseURL!);
      for (const path of [
        "/",
        "/design-system/admin",
        "/design-system/account",
        "/login",
        "/register",
        "/become-a-tutor",
        "/forgot-password",
        "/admin/login",
      ]) {
        await page.goto(path);
        await expectNoSidewaysScroll(page);
      }
    }
  });
}
