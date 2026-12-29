import { expect, test } from "@playwright/test";
import { expectToFitPhones, logInAsAdmin, setLanguage } from "./helpers";

test("admin changes fees and company details, and visitors see them at once", async ({
  page,
  browser,
  baseURL,
}) => {
  test.slow();
  const visitorContext = await browser.newContext({ baseURL });
  const visitor = await visitorContext.newPage();
  await setLanguage(visitor, "en", baseURL!);
  await setLanguage(page, "en", baseURL!);
  await visitor.goto("/become-a-tutor");
  await expect(visitor.getByText("One-time platform fee (25%)")).toBeVisible();
  await expect(visitor.getByText("− ৳1,500")).toBeVisible();

  await logInAsAdmin(page);
  await page.getByRole("link", { name: "Settings" }).click();
  await page.getByRole("textbox", { name: "Hotline" }).fill("09600-123456");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(page.getByText("Saved")).toBeVisible();

  await page.getByRole("tab", { name: "Fees & pricing" }).click();
  const slabs = page.locator("form", { hasText: "Placement fee slabs" });
  await slabs.getByLabel("Rate %").nth(1).fill("90");
  await slabs.getByRole("button", { name: "Save" }).click();
  await expect(slabs.getByRole("alert")).toBeVisible();
  await slabs.getByLabel("Rate %").nth(1).fill("10");
  await slabs.getByRole("button", { name: "Save" }).click();
  await expect(slabs.getByText("Saved")).toBeVisible();

  await visitor.reload();
  await expect(visitor.getByText("One-time platform fee (10%)")).toBeVisible();
  await expect(visitor.getByText("− ৳600")).toBeVisible();
  await expect(visitor.getByRole("contentinfo")).toContainText("09600-123456");
  await visitorContext.close();
});

test("admin manages areas, categories and the team", async ({ page, baseURL }) => {
  test.slow();
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);

  await page.getByRole("link", { name: "Areas & categories" }).click();
  await page.getByRole("button", { name: "+ Area", exact: true }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Name in English").fill("Wari");
  await dialog.getByLabel("Name in Bangla").fill("ওয়ারী");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByRole("button", { name: "Wari" })).toBeVisible();

  // Not enough verified tutors yet.
  await page.getByRole("switch", { name: "Wari is live" }).click();
  await expect(page.getByText("does not have enough verified tutors")).toBeVisible();
  await expect(page.getByRole("switch", { name: "Wari is live" })).not.toBeChecked();

  await page.getByRole("tab", { name: "Categories" }).click();
  await page.getByRole("button", { name: "Sports & fitness", exact: true }).click();
  await dialog.getByLabel("Status").selectOption("review");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByRole("row", { name: /Sports & fitness/ })).toContainText("Policy review");

  await page.getByRole("link", { name: "Settings" }).click();
  await page.getByRole("tab", { name: "Roles & team" }).click();
  await page.getByRole("button", { name: "+ Add team member" }).click();
  await dialog.getByLabel("Full name").fill("Mim Akter");
  await dialog.getByLabel("Mobile number").fill("123");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(dialog.getByRole("textbox", { name: "Mobile number" })).toHaveAttribute(
    "aria-invalid",
    "true",
  );
  await dialog.getByLabel("Mobile number").fill("01811223344");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(dialog.getByText("Temporary password for Mim Akter")).toBeVisible();
  await dialog.getByRole("button", { name: "Close" }).click();
  await expect(page.getByRole("row", { name: /Mim Akter/ })).toContainText("Operations");

  await expectToFitPhones(page, ["/admin/catalog", "/admin/settings"], baseURL!);
});
