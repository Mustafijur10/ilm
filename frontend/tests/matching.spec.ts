import { expect, test } from "@playwright/test";
import {
  artisan,
  createGuardian,
  createTutor,
  expectToFitPhones,
  logIn,
  logInAsAdmin,
  newPhone,
  register,
  setLanguage,
} from "./helpers";

test("a guardian and a tutor agree on a demo", async ({ browser, page, baseURL }) => {
  test.slow();
  artisan(`App\\Models\\Area::where('slug', 'mirpur')->update(['is_live' => true]);`);
  const [guardianPhone, tutorPhone, tutor] = [newPhone(), newPhone(), `Sadia Afrin ${newPhone()}`];
  createGuardian("Farhana Akter", guardianPhone);
  createTutor(tutor, tutorPhone);

  // Answers given as a visitor survive the login.
  await setLanguage(page, "en", baseURL!);
  await page.goto("/post-requirement");
  await page.getByRole("button", { name: "Continue" }).click();
  await expect(page.getByText("Choose at least one subject.")).toBeVisible();
  await page.getByRole("checkbox", { name: "Physics" }).check({ force: true });
  await page.getByRole("button", { name: "Continue" }).click();
  await page.getByLabel("Area").selectOption({ label: "Mirpur 10" });
  await page.getByRole("checkbox", { name: "Sat" }).check({ force: true });
  await expect(page.getByText(/verified tutors? fits?/)).toBeVisible();
  await page.getByRole("button", { name: "Continue" }).click();
  await page.getByLabel("Fixed monthly salary").fill("6000");
  await page.getByRole("button", { name: "Continue" }).click();
  await page.getByRole("link", { name: "Log in" }).last().click();
  await expect(page).toHaveURL("/login");
  await logIn(page, guardianPhone);
  await expect(page).toHaveURL("/guardian");
  await page.getByRole("link", { name: "Finish and post it" }).click();
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Post requirement" }).click();
  await expect(page.getByRole("heading", { name: "Requirement posted" })).toBeVisible();
  await page.getByRole("link", { name: "View my requirement" }).click();
  await expect(page.getByText("No tutor has applied yet")).toBeVisible();
  const requirement = page.url();
  const id = requirement.split("/").at(-1);

  const other = await browser.newContext({ baseURL });
  const tutorPage = await other.newPage();
  await setLanguage(tutorPage, "en", baseURL!);
  await tutorPage.goto("/login");
  await logIn(tutorPage, tutorPhone);
  await expect(tutorPage).toHaveURL("/teacher");
  await tutorPage.goto(`/teacher/jobs/${id}`);
  await expect(tutorPage.getByText("৳1,500")).toBeVisible();
  await tutorPage.getByLabel("Message to the guardian").fill("I live nearby.");
  await tutorPage.getByRole("button", { name: "Apply" }).click();
  await expect(tutorPage.getByText("The guardian has your application.")).toBeVisible();

  await page.goto(requirement);
  await expect(page.getByText("I live nearby.")).toBeVisible();
  await page.getByRole("button", { name: "Shortlist" }).click();
  await page.getByRole("button", { name: "Show phone number" }).click();
  await expect(page.getByRole("link", { name: `+88${tutorPhone}` })).toBeVisible();
  const tomorrow = new Date(Date.now() + 86_400_000).toISOString().slice(0, 10);
  await page.getByLabel("Date and time").fill(`${tomorrow}T17:30`);
  await page.getByRole("button", { name: "Propose this time" }).click();
  await expect(page.getByText(/You proposed .*5:30/)).toBeVisible();

  await tutorPage.goto("/teacher/placements");
  await tutorPage.getByRole("button", { name: "Accept" }).click();
  await expect(tutorPage.getByText(/Agreed: .*5:30/)).toBeVisible();
  await page.reload();
  await expect(page.getByText(/Agreed: .*5:30/)).toBeVisible();

  await expectToFitPhones(page, ["/post-requirement", "/guardian", requirement], baseURL!);
  await expectToFitPhones(
    tutorPage,
    ["/teacher/jobs", `/teacher/jobs/${id}`, "/teacher/placements"],
    baseURL!,
  );
  await other.close();
});

test("a new guardian posts while waiting, and staff match by hand", async ({ page, baseURL }) => {
  test.slow();
  artisan(`App\\Models\\Area::where('slug', 'mirpur')->update(['is_live' => true]);`);
  const tutor = `Tasnim Kabir ${newPhone()}`;
  createTutor(tutor, newPhone());
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);
  await page.goto("/admin/requirements");
  await page.getByRole("link", { name: "+ Add from phone call" }).click();
  await page.getByLabel("Guardian’s name").fill("Karim Uddin");
  await page.getByLabel("Mobile number").fill(newPhone());
  await page.getByRole("checkbox", { name: "Physics" }).check({ force: true });
  await page.getByRole("combobox", { name: "Area" }).selectOption({ label: "Mirpur 10" });
  await page.getByRole("checkbox", { name: "Sat" }).check({ force: true });
  await page.getByLabel("Fixed monthly salary").fill("6000");
  await page.getByRole("button", { name: "Save requirement" }).click();
  await expect(page.getByText("Karim Uddin")).toBeVisible();
  // Earlier tests leave tutors behind, and the list shows the best fifteen.
  const pick = page.getByRole("checkbox", { name: /^Pick / }).first();
  await pick.check();
  await page.getByRole("button", { name: "Send shortlist to guardian" }).click();
  await expect(page.getByText("Shortlist sent.")).toBeVisible();
  await expect(page.getByText("Already sent or applied").first()).toBeVisible();
  await expectToFitPhones(page, [page.url(), "/admin/requirements/new"], baseURL!);
});

test("registering in the middle of posting keeps the answers", async ({ page, baseURL }) => {
  test.slow();
  await setLanguage(page, "en", baseURL!);
  await page.goto("/post-requirement");
  await page.getByRole("checkbox", { name: "Physics" }).check({ force: true });
  await page.getByRole("button", { name: "Continue" }).click();
  await page.getByRole("radio", { name: "Online" }).check({ force: true });
  await page.getByRole("checkbox", { name: "Mon" }).check({ force: true });
  await page.getByRole("button", { name: "Continue" }).click();
  await page.getByLabel("Fixed monthly salary").fill("4000");
  await page.getByRole("button", { name: "Continue" }).click();
  await register(page, { role: "Guardian", name: "Rahima Begum", phone: newPhone() });
  await page.getByRole("link", { name: "Finish and post it" }).click();
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Post requirement" }).click();
  await expect(page.getByText("as soon as our team approves your account")).toBeVisible();
});

test("people in an area that is not open can join its waitlist", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.goto("/tutors/gulshan");
  await page.getByLabel("Mobile number").fill("123");
  await page.getByRole("button", { name: "Join the waitlist" }).click();
  await expect(page.getByText("Use a Bangladeshi mobile number")).toBeVisible();
  await page.getByLabel("Mobile number").fill(newPhone());
  await page.getByRole("button", { name: "Join the waitlist" }).click();
  await expect(page.getByText("We will send you an SMS.")).toBeVisible();
});
