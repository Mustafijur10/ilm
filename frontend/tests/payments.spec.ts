import { expect, test } from "@playwright/test";
import {
  artisan,
  createGuardian,
  expectToFitPhones,
  logIn,
  logInAsAdmin,
  newPhone,
  setLanguage,
} from "./helpers";

test("a guardian pays, asks for a refund and gets it", async ({ browser, page, baseURL }) => {
  test.slow();
  const [phone, name] = [newPhone(), `Rafiq Ahmed ${newPhone()}`];
  createGuardian(name, phone);
  const id = artisan(`echo App\\Models\\Requirement::factory()->forSubjects('Physics')
    ->create(['guardian_id' => App\\Models\\User::firstWhere('phone', '+88${phone}')->id])->id;`)
    .split(/\s+/)
    .at(-1);

  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, phone);
  await expect(page).toHaveURL("/guardian");
  await page.goto(`/guardian/requirements/${id}`);
  await page.getByLabel("Package").selectOption("matching-plus");
  await page.getByRole("button", { name: "Continue to payment" }).click();
  await expect(page).toHaveURL(/\/checkout\/ILM-\d+$/);
  const order = page.url().split("/").at(-1)!;

  // A failed try, and then a good one.
  await page.getByRole("button", { name: "Pay ৳499" }).click();
  await expect(page.getByText("Please agree to continue.")).toBeVisible();
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Pay ৳499" }).click();
  await page.getByRole("link", { name: "Let it fail" }).click();
  await expect(page.getByRole("heading", { name: "Payment did not go through" })).toBeVisible();
  await page.getByRole("link", { name: "Try again" }).click();
  await page.getByRole("radio", { name: /Nagad/ }).check();
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Pay ৳499" }).click();
  await page.getByRole("link", { name: "Pay successfully" }).click();
  await expect(page.getByRole("heading", { name: "Payment successful" })).toBeVisible();
  await expect(page.getByText(`Receipt ${order}`)).toBeVisible();
  await expectToFitPhones(page, [`/checkout/${order}/result`], baseURL!);
  await page.getByRole("button", { name: "Ask for a refund" }).click();
  await page.getByRole("button", { name: "Send request" }).click();
  await expect(page.getByText("We received your refund request")).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/payments");
  await expect(staff.getByRole("row").filter({ hasText: name }).first()).toContainText("৳499");
  await staff.getByRole("link", { name: /^Refunds/ }).click();
  await staff.getByRole("row").filter({ hasText: name }).getByRole("button").click();
  await staff.getByRole("button", { name: "Approve refund" }).click();
  await expect(staff.getByRole("row").filter({ hasText: name })).toContainText(/To send|Sent/);
  await expect
    .poll(async () => {
      await page.reload();
      return page.getByText("We sent back ৳499.").count();
    })
    .toBe(1);
  await expectToFitPhones(
    staff,
    ["", "?tab=checking", "?tab=refunds", "?tab=gateways", "?tab=coupons"].map((tab) => `/admin/payments${tab}`),
    baseURL!,
  );
  await staffContext.close();
});

test("finance confirms a bank transfer", async ({ browser, page, baseURL }) => {
  test.slow();
  const [phone, reference] = [newPhone(), `FT${newPhone()}`];
  createGuardian("Selina Khatun", phone);
  artisan(`$r = App\\Models\\Requirement::factory()->forSubjects('Physics')
    ->create(['guardian_id' => App\\Models\\User::firstWhere('phone', '+88${phone}')->id]);`);
  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, phone);
  await page.getByRole("link", { name: /^Open REQ/ }).click();
  await page.getByRole("button", { name: "Continue to payment" }).click();
  await page.getByRole("radio", { name: /Bank transfer/ }).check();
  await expectToFitPhones(page, [page.url()], baseURL!);
  await page.getByRole("radio", { name: /Bank transfer/ }).check();
  await page.getByLabel("Transaction or reference number").fill(reference);
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "I have sent the money" }).click();
  await expect(page.getByRole("heading", { name: "Payment is being checked" })).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/payments?tab=checking");
  const row = staff.getByRole("row").filter({ hasText: reference });
  await row.getByRole("button", { name: "Confirm payment" }).click();
  await expect(row).toHaveCount(0);
  await page.reload();
  await expect(page.getByRole("heading", { name: "Payment successful" })).toBeVisible();
  await staffContext.close();
});
