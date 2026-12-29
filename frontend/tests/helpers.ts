import { execFileSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import path from "node:path";
import { expect, type Page } from "@playwright/test";

const BACKEND = path.resolve(process.env.E2E_BACKEND ?? "../backend");
const SMS_FILE = path.join(BACKEND, "storage/logs/sms-e2e.log");

export async function setLanguage(page: Page, locale: "bn" | "en", baseURL: string) {
  await page.context().addCookies([
    { name: "ILM_LOCALE", value: locale, url: baseURL },
  ]);
}

/** A mobile number no earlier test or run has used. */
export function newPhone() {
  const digits = String(Math.floor(Math.random() * 1e8)).padStart(8, "0");
  return `017${digits}`;
}

function messagesTo(phone: string) {
  if (!existsSync(SMS_FILE)) return [];
  return readFileSync(SMS_FILE, "utf8")
    .split(/\r?\n/)
    .filter(Boolean)
    .map((line) => JSON.parse(line) as { to: string; message: string })
    .filter(({ to }) => to === `+88${phone}`)
    .map(({ message }) => message);
}

/** Waits for the nth SMS to this number, because it is sent after the page answers. */
export async function sms(phone: string, count = 1) {
  await expect.poll(() => messagesTo(phone).length).toBeGreaterThanOrEqual(count);
  return messagesTo(phone)[count - 1];
}

export async function enterCode(page: Page, phone: string, count = 1) {
  const code = (await sms(phone, count)).match(/\d{6}/)![0];
  await page.getByLabel("Digit 1 of 6").click();
  await page.keyboard.type(code);
  await page.getByRole("button", { name: "Verify" }).click();
}

export async function register(
  page: Page,
  person: { role: "Guardian" | "Tutor"; name: string; phone: string },
) {
  await page.goto("/register");
  await page.getByRole("radio", { name: new RegExp(`^${person.role}`) }).check({ force: true });
  await fillRegistration(page, person);
}

/** Fills the form for the chosen role and confirms the phone. */
export async function fillRegistration(
  page: Page,
  person: { role: "Guardian" | "Tutor"; name: string; phone: string },
) {
  await page.getByLabel("Full name").fill(person.name);
  await page.getByLabel("Mobile number").fill(person.phone);
  await page.getByLabel("Area").selectOption({ label: "Uttara" });
  if (person.role === "Tutor") await page.getByLabel("Gender").selectOption("female");
  await page.getByLabel("Password", { exact: true }).fill("secret123");
  await page.getByLabel("Confirm password").fill("secret123");
  await page.getByRole("checkbox").check();
  await page.getByRole("button", { name: "Create account" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, person.phone);
  await expect(page).toHaveURL("/account/pending");
}

/** Returns the temporary password. */
export function createAdmin(phone: string, name: string) {
  const output = execFileSync("php", ["artisan", "ilm:create-admin", phone, name], {
    cwd: BACKEND,
    encoding: "utf8",
    env: { ...process.env, DB_DATABASE: "ilm_e2e" },
  });
  return output.match(/24 hours\): (\S{8})/)![1];
}

/** Runs PHP in the test database and returns what it prints. */
export function artisan(code: string) {
  return execFileSync("php", ["artisan", "tinker", "--execute", code.replace(/\s+/g, " ")], {
    cwd: BACKEND,
    encoding: "utf8",
    env: { ...process.env, DB_DATABASE: "ilm_e2e" },
  }).trim();
}

/** A verified tutor whom visitors can find. Returns the address of the profile. */
export function createTutor(name: string, phone: string) {
  const printed = artisan(`
    $user = App\\Models\\User::factory()->withRole(App\\Domain\\Accounts\\Enums\\Role::Tutor)
      ->create(['name' => '${name}', 'phone' => '+88${phone}', 'gender' => 'female']);
    $tutor = App\\Models\\TutorProfile::factory()->for($user)->teaching('Physics', 6000, ['Class 9', 'Class 10'])
      ->in('mirpur-10', 'kazipara')->free([6, 1])->create(['level' => 3]);
    $tutor->verifications()->createMany([['level' => 2, 'status' => 'approved'], ['level' => 3, 'status' => 'approved']]);
    echo $tutor->slug;`);
  return `/tutor/${printed.split(/\s+/).at(-1)}`;
}

/** An approved guardian. */
export function createGuardian(name: string, phone: string) {
  artisan(`App\\Models\\User::factory()->withRole(App\\Domain\\Accounts\\Enums\\Role::Guardian)
    ->create(['name' => '${name}', 'phone' => '+88${phone}']);`);
}

/** Fills the login form that is open. The factories give everyone this password. */
export async function logIn(page: Page, phone: string, password = "password1") {
  const form = page.getByRole("tabpanel", { name: "Password" });
  await form.getByLabel("Mobile number or email").fill(phone);
  await form.getByLabel("Password").fill(password);
  await form.getByRole("button", { name: "Log in" }).click();
}

/** Creates a super admin and logs in with the first password and an SMS code. */
export async function logInAsAdmin(page: Page, name = "Sadia Rahman") {
  const phone = newPhone();
  const temporary = createAdmin(phone, name);
  await page.goto("/admin/login");
  await page.getByLabel("Mobile number or email").fill(phone);
  await page.getByLabel("Password").fill(temporary);
  await page.getByRole("button", { name: "Log in" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, phone);
  await expect(page).toHaveURL("/set-password");
  await page.getByLabel("New password", { exact: true }).fill("staffpass1");
  await page.getByLabel("Confirm new password").fill("staffpass1");
  await page.getByRole("button", { name: "Save password" }).click();
  await expect(page).toHaveURL("/admin");
}

/** A real picture, drawn by the browser. */
export async function picture(page: Page, name: string, width = 1200, height = 800) {
  const data = await page.evaluate(
    ([w, h]) => {
      const canvas = document.createElement("canvas");
      canvas.width = w;
      canvas.height = h;
      canvas.getContext("2d")!.fillRect(0, 0, w / 2, h / 2);
      return canvas.toDataURL("image/png").split(",")[1];
    },
    [width, height],
  );
  return { name, mimeType: "image/png", buffer: Buffer.from(data, "base64") };
}

export async function expectNoSidewaysScroll(page: Page) {
  const extra = await page.evaluate(
    () =>
      document.documentElement.scrollWidth -
      document.documentElement.clientWidth,
  );
  expect(extra).toBeLessThanOrEqual(0);
}

/** Opens pages at phone width, in both languages. */
export async function expectToFitPhones(page: Page, paths: string[], baseURL: string) {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const locale of ["bn", "en"] as const) {
    await setLanguage(page, locale, baseURL);
    for (const path of paths) {
      await page.goto(path, { waitUntil: "networkidle" });
      await expectNoSidewaysScroll(page);
    }
  }
}
