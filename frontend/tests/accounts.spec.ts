import { readFile } from "node:fs/promises";
import { expect, test, type Page } from "@playwright/test";
import { enterCode, logInAsAdmin, newPhone, register, sms, setLanguage } from "./helpers";

test.beforeEach(async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
});

/** Next.js keeps earlier pages in the document, hidden. Roles skip those. */
function visibleField(page: Page, label: string) {
  return page.getByRole("textbox", { name: label, exact: true });
}

async function logIn(page: Page, phone: string, password: string) {
  await visibleField(page, "Mobile number or email").fill(phone);
  await visibleField(page, "Password").fill(password);
  await page.getByRole("button", { name: "Log in" }).click();
}

test("a person registers, waits, is approved by staff and logs in", async ({
  page,
  browser,
  baseURL,
}) => {
  test.slow();
  const guardian = { role: "Guardian" as const, name: "Farhana Akter", phone: newPhone() };
  await register(page, guardian);
  await expect(
    page.getByRole("heading", { name: "Your account is under review" }),
  ).toBeVisible();

  // A waiting guardian may prepare requirements, and open nothing else.
  await page.goto("/guardian");
  await expect(page.getByText("No requirements yet")).toBeVisible();
  await page.goto("/family");
  await expect(page).toHaveURL("/account/pending");

  // Staff: temporary password, then the SMS code, then their own password.
  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await staff.goto("/admin/approvals");
  await expect(staff).toHaveURL("/admin/login");
  await logInAsAdmin(staff);

  await staff.getByRole("link", { name: "New user approvals" }).click();
  const row = staff.getByRole("table").getByRole("link", { name: guardian.phone.slice(1) });
  await row.click();
  const review = staff.getByRole("region", { name: "Review account" });
  await expect(review.getByText(guardian.name)).toBeVisible();

  await review.getByRole("button", { name: "Reject" }).click();
  await expect(review.getByText("The reason field is required.")).toBeVisible();
  await review.getByRole("button", { name: "Approve" }).click();
  await expect(row).toHaveCount(0);
  expect(await sms(guardian.phone, 2)).toContain("your account is approved");

  // Approved: the same browser now reaches its own dashboard, and only that one.
  await page.goto("/account/pending");
  await expect(page).toHaveURL("/guardian");
  for (const other of ["/admin", "/admin/approvals", "/teacher", "/student", "/family", "/consultant"]) {
    await page.goto(other);
    await expect(page).toHaveURL("/guardian");
  }
  await staff.goto("/guardian");
  await expect(staff).toHaveURL("/admin");
  await staffContext.close();

  await page.getByRole("button", { name: "Log out" }).click();
  await expect(page).toHaveURL("/login");
  await page.goto("/guardian");
  await expect(page).toHaveURL("/login");
  await logIn(page, guardian.phone, "secret123");
  await expect(page).toHaveURL("/guardian");
});

test("text typed before the page has loaded is kept", async ({ page }) => {
  let release = () => {};
  const slowNetwork = new Promise<void>((done) => (release = done));
  await page.route(/\/_next\/static\/.*\.js/, async (route) => {
    await slowNetwork;
    await route.continue();
  });
  await page.goto("/login", { waitUntil: "commit" });
  const phone = visibleField(page, "Mobile number or email");
  await phone.fill("01712345678");
  await expect(page.getByRole("button", { name: "Log in" })).toBeDisabled();
  release();
  await expect(page.getByRole("button", { name: "Log in" })).toBeEnabled();
  await expect(phone).toHaveValue("01712345678");

  await phone.fill("01812345678");
  await page.getByRole("tab", { name: "One-time code" }).click();
  await expect(phone).toHaveValue("01812345678");
});

test("a forgotten password can be replaced", async ({ page }) => {
  const tutor = { role: "Tutor" as const, name: "Nusrat Jahan", phone: newPhone() };
  await register(page, tutor);
  await page.getByRole("button", { name: "Log out" }).click();

  await page.getByRole("link", { name: "Forgot password?" }).click();
  // The login page has a field with the same name.
  await expect(page).toHaveURL("/forgot-password");
  await visibleField(page, "Mobile number or email").fill(tutor.phone);
  await page.getByRole("button", { name: "Send reset code" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, tutor.phone, 2);
  await expect(page).toHaveURL("/reset-password");
  await page.getByLabel("New password", { exact: true }).fill("brandnew1");
  await page.getByLabel("Confirm new password").fill("brandnew1");
  await page.getByRole("button", { name: "Save password" }).click();

  await expect(page.getByText("Password updated.")).toBeVisible();
  await logIn(page, tutor.phone, "secret123");
  await expect(page.getByText("The login or password is not correct.")).toBeVisible();
  await logIn(page, tutor.phone, "brandnew1");
  await expect(page).toHaveURL("/account/pending");
});

test("people download their data and delete their account", async ({ page }) => {
  const guardian = { role: "Guardian" as const, name: "Farhana Akter", phone: newPhone() };
  await register(page, guardian);
  await page.goto("/notifications");

  const file = page.waitForEvent("download");
  await page.getByRole("link", { name: "Download my data" }).click();
  const copy = await readFile(await (await file).path(), "utf8");
  expect(JSON.parse(copy).account.phone).toBe(`+88${guardian.phone}`);

  await page.getByRole("button", { name: "Delete my account" }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Your password").fill("wrong-one1");
  await dialog.getByRole("button", { name: "Delete for good" }).click();
  await expect(dialog.getByText("The password is incorrect.")).toBeVisible();
  await dialog.getByLabel("Your password").fill("secret123");
  await dialog.getByRole("button", { name: "Delete for good" }).click();
  await expect(page).toHaveURL("/");

  await page.goto("/login");
  await logIn(page, guardian.phone, "secret123");
  await expect(page.getByText("The login or password is not correct.")).toBeVisible();
});

test("a one-time code logs in, and a wrong code is explained", async ({ page }) => {
  const phone = newPhone();
  await register(page, { role: "Guardian", name: "Rafiq Islam", phone });
  await page.getByRole("button", { name: "Log out" }).click();

  await page.getByRole("tab", { name: "One-time code" }).click();
  await visibleField(page, "Mobile number or email").fill(phone);
  await page.getByRole("button", { name: "Send login code" }).click();
  await expect(page.getByText(/\+880 17•• ••• \d{3}/)).toBeVisible();

  const right = (await sms(phone, 2)).match(/\d{6}/)![0];
  await page.getByLabel("Digit 1 of 6").click();
  await page.keyboard.type(right === "000000" ? "111111" : "000000");
  await page.getByRole("button", { name: "Verify" }).click();
  await expect(page.getByText("4 tries left")).toBeVisible();
  await enterCode(page, phone, 2);
  await expect(page).toHaveURL("/account/pending");
});

test("going back from the code page gives a working form again", async ({ page }) => {
  const [first, second] = [newPhone(), newPhone()];
  await page.goto("/forgot-password");
  await visibleField(page, "Mobile number or email").fill(first);
  await page.getByRole("button", { name: "Send reset code" }).click();
  await expect(page.getByText(`••• ${first.slice(-3)}`)).toBeVisible();

  await page.getByRole("link", { name: "Back" }).click();
  await visibleField(page, "Mobile number or email").fill(second);
  await page.getByRole("button", { name: "Send reset code" }).click();
  await expect(page.getByText(`••• ${second.slice(-3)}`)).toBeVisible();
});

test("the register form explains mistakes in the visitor's language", async ({
  page,
  baseURL,
}) => {
  await setLanguage(page, "bn", baseURL!);
  await page.goto("/register");
  await page.getByRole("button", { name: "অ্যাকাউন্ট খুলুন" }).click();
  await expect(page.getByText("পুরো নাম দিন।")).toBeVisible();
  await expect(page.getByText("এগিয়ে যেতে সম্মতি দিন।")).toBeVisible();
  await expect(page).toHaveURL("/register");
});

test("pages in the middle of a flow cannot be opened directly", async ({ page }) => {
  for (const [from, to] of [
    ["/verify", "/login"],
    ["/reset-password", "/forgot-password"],
    ["/set-password", "/login"],
    ["/account/pending", "/login"],
    ["/admin", "/admin/login"],
  ]) {
    await page.goto(from);
    await expect(page).toHaveURL(to);
  }
});
