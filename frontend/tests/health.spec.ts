import { expect, test } from "@playwright/test";

test("home page shows the API and database are working", async ({ page }) => {
  await page.goto("/en");
  for (const name of ["Website", "API", "Database"]) {
    await expect(
      page.locator("#content li").filter({ hasText: name }),
    ).toHaveText(`${name}Working`);
  }
});
