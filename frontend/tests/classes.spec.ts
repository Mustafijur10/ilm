import { expect, test, type Page } from "@playwright/test";
import {
  artisan,
  createTutor,
  enterCode,
  expectToFitPhones,
  logIn,
  logInAsAdmin,
  newPhone,
  setLanguage,
  sms,
} from "./helpers";

const visit = async (page: Page, path: string, phone: string, home: string) => {
  await page.goto(path);
  await logIn(page, phone);
  await expect(page).toHaveURL(home);
};

/** A day in Bangladesh, counted from today. */
const day = (offset: number) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" }).format(Date.now() + offset * 86_400_000);

test("a teacher opens a classroom and staff approve it", async ({ browser, page, baseURL }) => {
  test.slow();
  const [phone, title] = [newPhone(), `Physics evening ${Date.now() % 1e5}`];
  createTutor("Nusrat Jahan", phone);
  await setLanguage(page, "en", baseURL!);
  await page.goto("/teach/open-classroom");
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
  await visit(page, "/login", phone, "/teacher");
  await page.goto("/teacher/classrooms/new");
  await page.getByLabel("Monthly fee (৳)").fill("1000");
  await expect(page.getByText("৳22,500")).toBeVisible();
  await page.getByRole("button", { name: "Save as draft" }).click();
  await expect(page.getByLabel("Name of the class")).toHaveAttribute("aria-invalid", "true");
  await page.getByLabel("Name of the class").fill(title);
  await page.getByLabel("What will students learn?").fill("Two chapters a month with a weekly test.");
  await page.getByLabel("Subject", { exact: true }).selectOption({ label: "Physics" });
  await page.getByLabel("First day").fill(day(1));
  await page.getByRole("button", { name: "+ Add a time" }).click();
  await page.getByRole("button", { name: "Save as draft" }).click();
  await expect(page).toHaveURL(/\/teacher\/classrooms\/\d+$/);
  const mine = new URL(page.url()).pathname;
  await page.getByRole("button", { name: "Send for review" }).click();
  await expect(page.getByText("Our team is looking at this classroom.")).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/classes?status=review");
  await staff.getByRole("link", { name: `Look at ${title}` }).click();
  await staff.getByRole("button", { name: "Approve" }).click();
  await expect(staff.getByRole("button", { name: "Pause" })).toBeVisible();
  const admin = new URL(staff.url()).pathname;

  await page.reload();
  await expect(page.getByText("Invite link", { exact: true })).toBeVisible();
  await page.goto("/classes");
  await expect(page.getByRole("link", { name: new RegExp(title) }).first()).toBeVisible();

  await expectToFitPhones(page, [mine, `${mine}/edit`, "/teacher/classrooms", "/teacher"], baseURL!);
  await expectToFitPhones(
    staff,
    [
      admin,
      ...["classrooms", "revenue", "refunds", "rules"].map((tab) => `/admin/classes?tab=${tab}`),
      ...["action", "accounts", "messages"].map((tab) => `/admin/access?tab=${tab}`),
    ],
    baseURL!,
  );
  await staffContext.close();
});

test("a new student joins, pays and studies", async ({ browser, page, baseURL }) => {
  test.slow();
  const [teacherPhone, phone, title] = [newPhone(), newPhone(), `Chemistry batch ${Date.now() % 1e5}`];
  createTutor("Farhana Islam", teacherPhone);
  const [id, slug] = artisan(`$c = App\\Models\\Classroom::factory()->create(['title' => '${title}',
    'tutor_profile_id' => App\\Models\\User::firstWhere('phone', '+88${teacherPhone}')->tutorProfile->id]);
    echo $c->id.' '.$c->slug;`)
    .split(/\s+/)
    .slice(-2);

  await setLanguage(page, "en", baseURL!);
  await page.goto(`/classes/${slug}`);
  await page.getByRole("link", { name: /^Join/ }).first().click();
  await expect(page).toHaveURL(`/classes/${slug}/join`);
  await page.getByLabel("Student’s full name").fill("Rafi Hasan");
  await page.getByLabel("Student", { exact: true }).selectOption({ label: "Boy" });
  await page.getByLabel("Mobile number").fill(phone);
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Continue" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, phone);
  await expect(page).toHaveURL(/\/checkout\/ILM-\d+$/);
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Pay ৳1,500" }).click();
  await page.getByRole("link", { name: "Pay successfully" }).click();
  await expect(page.getByRole("heading", { name: "Payment successful" })).toBeVisible();

  // The login that came by SMS works, and asks for an own password.
  const password = (await sms(phone, 2)).match(/password: (\S+)/)![1];
  await page.context().clearCookies();
  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, phone, password);
  await expect(page).toHaveURL("/set-password");
  await page.getByLabel("New password", { exact: true }).fill("mysecret1");
  await page.getByLabel("Confirm new password").fill("mysecret1");
  await page.getByRole("button", { name: "Save password" }).click();
  await expect(page).toHaveURL("/student");
  await expect(page.getByText(title).first()).toBeVisible();

  const teacherContext = await browser.newContext({ baseURL });
  const teacher = await teacherContext.newPage();
  await setLanguage(teacher, "en", baseURL!);
  await visit(teacher, "/login", teacherPhone, "/teacher");
  await teacher.goto(`/teacher/classrooms/${id}`);
  await expect(teacher.getByRole("row").filter({ hasText: "Rafi Hasan" })).toBeVisible();

  await teacher.getByRole("tab", { name: "Messages" }).click();
  await teacher.getByLabel("Message to everybody").fill("Bring your lab book tomorrow.");
  await teacher.getByRole("button", { name: "Send", exact: true }).click();
  await expect(teacher.getByRole("listitem").filter({ hasText: "lab book" })).toBeVisible();

  await teacher.getByRole("tab", { name: "Notes & files" }).click();
  await teacher.getByRole("button", { name: "+ Add notes or a file" }).click();
  let dialog = teacher.getByRole("dialog");
  await dialog.getByLabel("Title").fill("Chapter 1 notes");
  await dialog.locator("input[type=file]").setInputFiles({
    name: "notes.pdf",
    mimeType: "application/pdf",
    buffer: Buffer.from("%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
  });
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(teacher.getByRole("link", { name: "Chapter 1 notes" })).toBeVisible();

  await teacher.getByRole("tab", { name: "Homework & tests" }).click();
  await teacher.getByRole("button", { name: "+ Give homework" }).click();
  dialog = teacher.getByRole("dialog");
  await dialog.getByLabel("Title").fill("Ten equations");
  await dialog.getByLabel("What should they do?").fill("Balance the equations on page 12.");
  await dialog.getByLabel("Due (Bangladesh time)").fill(`${day(3)}T20:00`);
  await dialog.getByLabel("Marks (optional)").fill("20");
  await dialog.getByRole("button", { name: "Save" }).click();
  await expect(teacher.getByRole("link", { name: "Ten equations" })).toBeVisible();

  await teacher.getByRole("button", { name: "+ New test" }).click();
  dialog = teacher.getByRole("dialog");
  await dialog.getByLabel("Title").fill("Quick test");
  await dialog.getByLabel("Opens").fill(`${day(-1)}T10:00`);
  await dialog.getByLabel("Closes").fill(`${day(2)}T22:00`);
  await dialog.getByLabel("Question 1", { exact: true }).fill("What is the symbol of gold?");
  await dialog.getByLabel("Answer 1", { exact: true }).fill("Ag");
  await dialog.getByLabel("Answer 2", { exact: true }).fill("Au");
  await dialog.getByLabel("Answer 2 is right").check();
  await dialog.getByRole("button", { name: "Save test" }).click();
  await expect(teacher.getByRole("link", { name: "Quick test" })).toBeVisible();

  await page.goto("/student");
  await expect(page.getByText("Bring your lab book tomorrow.")).toBeVisible();
  await page.getByRole("link", { name: /Ten equations/ }).first().click();
  await expect(page).toHaveURL(/\/student\/assignments\/\d+\?enrolment=\d+$/);
  const homework = page.url().replace(baseURL!, "");
  await page.getByRole("textbox").first().fill("2H2 + O2 = 2H2O");
  await page.getByRole("button", { name: /^(Hand in|Send)/ }).click();
  await expect(page.getByText("2H2 + O2 = 2H2O").first()).toBeVisible();

  await page.goto("/student");
  await page.getByRole("link", { name: /Quick test/ }).first().click();
  await expect(page).toHaveURL(/\/student\/tests\/\d+\?enrolment=\d+$/);
  const quiz = new URL(page.url()).pathname;
  await page.getByRole("button", { name: /Start/ }).click();
  await page.getByRole("radio", { name: "Au" }).check({ force: true });
  await page.reload();
  await expect(page.getByRole("radio", { name: "Au" })).toBeChecked();
  await page.getByRole("button", { name: /Hand in|Finish/ }).click();
  await expect(page.getByText("1 of 1").first()).toBeVisible();

  await teacher.getByRole("link", { name: "Ten equations" }).click();
  await teacher.getByRole("button", { name: "Check the work of Rafi Hasan" }).click();
  await teacher.getByLabel("Mark (0 to 20)").fill("18");
  await teacher.getByLabel("Feedback").fill("Well done");
  await teacher.getByRole("dialog").getByRole("button", { name: "Save" }).click();
  await expect(teacher.getByText("18 of 20")).toBeVisible();
  await page.goto(homework);
  await expect(page.getByText("Well done")).toBeVisible();

  await page.goto("/student/notes");
  await expectToFitPhones(
    page,
    [
      "/classes",
      `/classes/${slug}`,
      `/classes/${slug}/join`,
      "/teach/open-classroom",
      "/student",
      "/student/classes",
      homework,
      quiz,
      "/student/schedule",
      "/student/notes",
      "/student/payments",
      "/student/profile",
    ],
    baseURL!,
  );
  await expectToFitPhones(
    teacher,
    [
      new URL(teacher.url()).pathname,
      `/teacher/classrooms/${id}`,
      "/teacher/students",
      "/teacher/schedule",
      "/teacher/notes",
    ],
    baseURL!,
  );
  await teacherContext.close();
});
