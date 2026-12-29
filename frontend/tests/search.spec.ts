import { expect, test } from "@playwright/test";
import { createTutor, expectToFitPhones, newPhone, setLanguage } from "./helpers";

test("a visitor finds a tutor and reads the profile", async ({ page, baseURL }) => {
  test.slow();
  const phone = newPhone();
  const profile = createTutor("Rumana Haque", phone);
  await setLanguage(page, "en", baseURL!);

  await page.goto("/tutors");
  const found = page.getByRole("article").filter({ hasText: "Rumana Haque" });
  await expect(found).toContainText("৳6,000");
  await page.getByRole("combobox", { name: "Subject or skill" }).fill("Physics");
  await page.getByRole("button", { name: "Search", exact: true }).click();
  await expect(page).toHaveURL("/tutors?q=Physics");
  await page.getByRole("combobox", { name: "Area" }).selectOption({ label: "Mirpur" });
  await expect(page).toHaveURL("/tutors/mirpur?q=Physics");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("Verified tutors in Mirpur");
  await expect(found).toContainText("% match");

  // Choices search at once, and "Back" brings the earlier ones back.
  await page.getByRole("radio", { name: "Male", exact: true }).check({ force: true });
  await expect(page).toHaveURL("/tutors/mirpur?q=Physics&gender=male");
  await expect(found).toHaveCount(0);
  await page.goBack();
  await expect(found).toBeVisible();
  await expect(page.getByRole("radio", { name: "Any", exact: true })).toBeChecked();
  await page.getByRole("checkbox", { name: "Mirpur 10" }).check();
  await expect(page).toHaveURL("/tutors/mirpur?q=Physics&part=mirpur-10");
  await expect(found).toBeVisible();

  await found.getByRole("link", { name: "Rumana Haque", exact: true }).click();
  await expect(page).toHaveURL(profile);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("Rumana Haque");
  await expect(
    page.getByRole("listitem").filter({ hasText: "Education verified" }),
  ).toBeVisible();
  expect(await page.content()).not.toContain(phone.slice(1));

  await expectToFitPhones(page, ["/tutors", "/tutors/mirpur?q=Physics", profile], baseURL!);
});

test("unknown areas and tutors show the not-found page", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  for (const path of ["/tutors/atlantis", "/tutor/nobody-123456"]) {
    await page.goto(path);
    await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();
  }
});
