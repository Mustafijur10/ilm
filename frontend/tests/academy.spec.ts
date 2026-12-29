import { expect, test } from "@playwright/test";
import { artisan, createTutor, expectToFitPhones, logIn, logInAsAdmin, newPhone, setLanguage } from "./helpers";

test("a family in Dubai books a trial, subscribes and sees its own time", async ({ browser, page, baseURL }) => {
  test.slow();
  const [teacherPhone, digits] = [newPhone(), newPhone().slice(-7)];
  const [teacher, parent, phone] = [`Umme Habiba ${digits.slice(-4)}`, `Nazmul Huda ${digits.slice(-4)}`, `+97150${digits}`];
  createTutor(teacher, teacherPhone);

  await setLanguage(page, "en", baseURL!);
  await page.goto("/academy");
  const converter = page.getByRole("region", { name: "Class time converter" });
  await converter.getByRole("button", { name: "United Arab Emirates" }).click();
  await converter.getByLabel("A time that suits you").selectOption("18:00");
  await expect(converter.getByRole("definition").filter({ hasText: "8:00 PM" })).toBeVisible();
  await page.getByLabel("Parent's name").fill(parent);
  await page.getByRole("button", { name: "Request free trial" }).click();
  await expect(page.getByLabel("WhatsApp number")).toHaveAttribute("aria-invalid", "true");
  await page.getByLabel("WhatsApp number").fill(phone);
  await page.getByLabel("Country").selectOption("AE");
  await page.getByLabel("Student's age").fill("8");
  await page.getByRole("button", { name: "Request free trial" }).click();
  await expect(page.getByRole("heading", { name: "We got your request" })).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/academy");
  await staff.getByRole("button", { name: `Plan the trial of ${parent}` }).click();
  let dialog = staff.getByRole("dialog");
  await dialog.getByLabel("Search a verified teacher").fill(teacher);
  await dialog.getByRole("radio", { name: teacher }).check();
  const tomorrow = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" }).format(Date.now() + 86_400_000);
  await dialog.getByLabel("Date and time in Dhaka").fill(`${tomorrow}T20:00`);
  await expect(dialog.getByText(/6:00 PM \(Dubai\)/)).toBeVisible();
  await dialog.getByLabel("Zoom or Google Meet link").fill("https://meet.google.com/abc-defg-hij");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(dialog).toBeHidden();

  await staff.getByRole("button", { name: `Enrol the student of ${parent}` }).click();
  dialog = staff.getByRole("dialog");
  await dialog.getByLabel("Student's name").fill("Zayan");
  await dialog.getByLabel("Pays in").selectOption("USD");
  await dialog.getByRole("button", { name: "+ Add a day" }).click();
  await dialog.getByRole("button", { name: "Enrol and send the login" }).click();
  await expect(dialog).toBeHidden();

  // The login came by SMS; the family replaces the password in the usual way.
  artisan(`App\\Models\\User::firstWhere('phone', '${phone}')->forceFill(['password' => 'password1', 'must_change_password' => false])->save();`);
  await page.goto("/login");
  await logIn(page, phone);
  await expect(page).toHaveURL("/family");
  await page.getByRole("button", { name: "Pay $30.00 for Zayan" }).click();
  await expect(page).toHaveURL(/\/checkout\//);
  await page.getByRole("checkbox").check();
  await page.getByRole("button", { name: "Pay $30.00" }).click();
  await page.getByRole("link", { name: "Pay successfully" }).click();
  await expect(page.getByRole("heading", { name: "Payment successful" })).toBeVisible();
  await page.goto("/family");
  const section = page.getByRole("region", { name: "Zayan" });
  await expect(section.getByText("8:00 PM (Dhaka)").first()).toBeVisible();
  await expect(section.getByRole("button", { name: /^Cancel the class of .*6:00 PM/ })).toHaveCount(8);
  await section.getByRole("button", { name: /^Cancel the class/ }).nth(1).click();
  await page.getByRole("dialog").getByRole("button", { name: "Cancel" }).click();
  await expect(section.getByText("Cancelled")).toBeVisible();

  // The first class is over: the teacher marks it and writes a report.
  artisan(`App\\Models\\AcademySession::where('status', 'planned')->whereRelation('subscription.user', 'phone', '${phone}')
    ->orderBy('starts_at')->first()->update(['starts_at' => now()->subHour()]);`);
  const teacherContext = await browser.newContext({ baseURL });
  const tutor = await teacherContext.newPage();
  await setLanguage(tutor, "en", baseURL!);
  await tutor.goto("/login");
  await logIn(tutor, teacherPhone);
  await expect(tutor).toHaveURL("/teacher");
  await tutor.goto("/teacher/academy");
  await tutor.getByRole("button", { name: "Mark the class of Zayan" }).click();
  await tutor.getByRole("dialog").getByRole("button", { name: "Save" }).click();
  await expect(tutor.getByRole("heading", { name: "Classes to mark" })).toBeHidden();
  await tutor.getByRole("button", { name: "Report of Zayan" }).click();
  await tutor.getByLabel("What did the student learn?").fill("Zayan reads the first ten letters without help.");
  await tutor.getByRole("button", { name: "Send to the family" }).click();
  await expect(tutor.getByText("Sent", { exact: true })).toBeVisible();

  await page.goto("/family/plan");
  await expect(page.getByText("reads the first ten letters")).toBeVisible();
  await expectToFitPhones(page, ["/academy", "/family", "/family/plan"], baseURL!);
  await expectToFitPhones(tutor, ["/teacher/academy"], baseURL!);
  await expectToFitPhones(staff, ["/admin/academy", "/admin/academy?tab=students", "/admin/academy?tab=plans"], baseURL!);

  await setLanguage(page, "en", baseURL!);
  await page.goto("/family/plan");
  await page.getByRole("button", { name: "Stop the plan of Zayan" }).click();
  await page.getByRole("radio", { name: "Stop now and send back $26.25" }).check();
  await page.getByRole("dialog").getByRole("button", { name: "Stop the plan" }).click();
  await expect(page.getByText("Ended", { exact: true })).toBeVisible();
  await staffContext.close();
  await teacherContext.close();
});
