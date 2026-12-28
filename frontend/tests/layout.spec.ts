import { expect, test, type Page } from "@playwright/test";

const WIDTHS = { phone: 390, tablet: 900, desktop: 1440 };

async function expectNoSidewaysScroll(page: Page) {
  const extra = await page.evaluate(
    () =>
      document.documentElement.scrollWidth -
      document.documentElement.clientWidth,
  );
  expect(extra).toBeLessThanOrEqual(0);
}

test("Bangla is the default and the language can be switched", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/");
  await expect(page.locator("html")).toHaveAttribute("lang", "bn");
  await page.getByRole("button", { name: "ভাষা ইংরেজিতে বদলান" }).click();
  await expect(page).toHaveURL(/\/en$/);
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
  await expect(page.getByRole("link", { name: "Find tutors" }).first()).toBeVisible();
});

test("the phone menu opens and closes", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/en");
  const link = page.locator("#mobile-menu").getByRole("link", { name: "Pricing" });
  await expect(link).toBeHidden();
  await page.getByRole("button", { name: "Open menu" }).click();
  await expect(link).toBeVisible();
  await page.getByRole("button", { name: "Close menu" }).click();
  await expect(link).toBeHidden();
});

test("unknown pages show the translated not found page", async ({ page }) => {
  const response = await page.goto("/en/no-such-page");
  expect(response?.status()).toBe(404);
  await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();
});

test("the admin theme is remembered", async ({ page }) => {
  await page.goto("/en/design-system/admin");
  await page.getByRole("button", { name: "Switch to dark theme" }).click();
  await expect(page.locator("[data-theme]")).toHaveAttribute("data-theme", "dark");
  await page.reload();
  await expect(page.locator("[data-theme]")).toHaveAttribute("data-theme", "dark");
});

test("the dashboard drawer opens on phones and closes with Escape", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/en/design-system/admin");
  await page.getByRole("button", { name: "Open menu" }).click();
  const drawer = page.getByRole("dialog", { name: "Dashboard menu" });
  await expect(drawer).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(drawer).toBeHidden();
});

test("the code input accepts typing, Bangla digits and backspace", async ({ page }) => {
  await page.goto("/en/design-system/account");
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
  test(`no page scrolls sideways on ${name}`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    for (const path of [
      "/",
      "/en",
      "/design-system/admin",
      "/en/design-system/admin",
      "/en/design-system/account",
    ]) {
      await page.goto(path);
      await expectNoSidewaysScroll(page);
    }
  });
}
