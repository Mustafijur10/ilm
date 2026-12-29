import { expect, test } from "@playwright/test";
import {
  expectToFitPhones,
  fillRegistration,
  logInAsAdmin,
  newPhone,
  picture,
  setLanguage,
  sms,
} from "./helpers";

test("a tutor completes the profile, sends the NID and gets the ID badge", async ({
  page,
  browser,
  baseURL,
}) => {
  test.setTimeout(180_000);
  await setLanguage(page, "en", baseURL!);
  const tutor = { role: "Tutor" as const, name: "Sadia Afrin", phone: newPhone() };
  await page.goto("/become-a-tutor");
  await fillRegistration(page, tutor);

  await page.getByRole("link", { name: "Complete my profile" }).click();
  await expect(page).toHaveURL("/teacher/profile");
  await page
    .locator('input[type="file"]')
    .setInputFiles(await picture(page, "me.png"));
  await expect(page.getByRole("img", { name: "Photo of Sadia Afrin" })).toBeVisible();

  const basics = page.locator("#basics form");
  await basics.getByLabel("About you").fill("Call me on 01712345678 for physics and chemistry lessons.");
  await basics.getByLabel("University, madrasa or college").fill("Jahangirnagar University");
  await basics.getByLabel("Years of teaching").fill("4");
  await basics.getByLabel("I teach", { exact: true }).selectOption("home");
  await basics.getByRole("button", { name: "Save" }).click();
  await expect(basics.getByLabel("About you")).toHaveAttribute("aria-invalid", "true");
  await basics
    .getByLabel("About you")
    .fill("I teach physics step by step, with a short test every week.");
  await basics.getByRole("button", { name: "Save" }).click();
  await expect(basics.getByText("Saved")).toBeVisible();

  const subjects = page.locator("#subjects");
  await subjects.getByLabel("Add a subject").selectOption({ label: "Physics" });
  await subjects.getByText("Class 9", { exact: true }).click();
  await subjects.getByLabel("Expected salary per month").fill("6000");
  await subjects.getByRole("button", { name: "Save" }).click();
  await expect(subjects.getByText("Saved")).toBeVisible();

  const schedule = page.locator("#schedule");
  await schedule.getByText("Dhaka", { exact: true }).click();
  await schedule.getByText("Mirpur 10", { exact: true }).click();
  await schedule.getByRole("checkbox", { name: "Sat, Evening" }).check({ force: true });
  await schedule.getByRole("button", { name: "Save" }).click();
  await expect(schedule.getByText("Saved")).toBeVisible();

  const references = page.locator("#references");
  for (const name of ["Abdul Karim", "Rehana Begum"]) {
    await references.getByLabel("Name").fill(name);
    await references.getByLabel("Mobile number").fill(newPhone());
    await references.getByLabel("How they know you").fill("Teacher");
    await references.getByRole("button", { name: "Add reference" }).click();
    await expect(references.getByText(name)).toBeVisible();
  }
  await expect(page.getByText("60%")).toBeVisible();

  await page.getByRole("link", { name: "Verification", exact: true }).click();
  await expect(page).toHaveURL("/teacher/verification");
  const identity = page.locator("#level-2");
  for (const label of ["NID front", "NID back", "Selfie"]) {
    await identity.getByLabel(label).first().setInputFiles(await picture(page, "photo.png"));
    await expect(identity.getByRole("button", { name: `Remove ${label}` })).toBeVisible();
  }
  await identity.getByRole("button", { name: "Send for checking" }).click();
  await expect(identity.getByText("In review")).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.getByRole("link", { name: "Tutors & verification" }).click();
  await staff.getByLabel("Name or mobile number").fill(tutor.phone);
  await staff.getByRole("button", { name: "Show" }).click();
  await expect(staff.getByRole("row", { name: /Sadia Afrin/ })).toContainText("ID review");

  const review = staff.getByRole("region", { name: "Verification review" });
  const opened = staff.waitForEvent("popup");
  await review.getByRole("button", { name: "NID front" }).click();
  const document = await opened;
  await document.waitForURL(/\/documents\/\d+/);
  await expect(document.locator("img")).toHaveJSProperty("naturalWidth", 1200);
  await document.close();
  await expect(review.getByText("Who viewed the documents")).toBeVisible();

  await review.getByRole("button", { name: "Approve" }).click();
  await expect(review.getByText("Tick every check before you approve.")).toBeVisible();
  for (const box of await review.getByRole("checkbox").all()) await box.check();
  for (const name of ["Abdul Karim", "Rehana Begum"]) {
    await review.getByRole("button", { name: `Mark ${name} as called` }).click();
    await expect(review.getByRole("button", { name: `Mark ${name} as called` })).toHaveCount(0);
  }
  await review.getByRole("button", { name: "Approve" }).click();
  await expect.poll(() => sms(tutor.phone, 2)).toContain("ID verified");
  await expectToFitPhones(staff, ["/admin/tutors?tab=all"], baseURL!);
  await staffContext.close();

  await page.reload();
  await expect(identity.getByText("Verified", { exact: true })).toBeVisible();

  await page.getByRole("link", { name: "Notifications, 1 unread" }).click();
  await expect(page).toHaveURL("/notifications");
  await expectToFitPhones(page, ["/notifications"], baseURL!);
  await page.getByRole("link", { name: /You earned the “ID verified” badge/ }).click();
  await expect(page).toHaveURL("/teacher/verification");
  await expect(page.getByRole("link", { name: "Notifications", exact: true })).toBeVisible();

  await page.goto("/admin/tutors");
  await expect(page).toHaveURL("/account/pending");
  await expectToFitPhones(page, ["/teacher/profile", "/teacher/verification"], baseURL!);
});

test("visitors cannot open tutor pages or staff pages", async ({ page }) => {
  for (const [from, to] of [
    ["/teacher/profile", "/login"],
    ["/teacher/verification", "/login"],
    ["/notifications", "/login"],
    ["/admin/tutors", "/admin/login"],
    ["/admin/settings", "/admin/login"],
    ["/admin/catalog", "/admin/login"],
  ]) {
    await page.goto(from);
    await expect(page).toHaveURL(to);
  }
});
