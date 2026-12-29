import { expect, test } from "@playwright/test";
import {
  artisan,
  createGuardian,
  createTutor,
  expectToFitPhones,
  logIn,
  logInAsAdmin,
  newPhone,
  picture,
  setLanguage,
} from "./helpers";

test("the home page shows slides, areas and a waitlist", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toHaveCount(1);
  const slides = page.getByRole("region", { name: "Featured" });
  await slides.getByRole("button", { name: "Pause slideshow" }).click();
  const first = await slides.getByRole("group").getAttribute("aria-label");
  await slides.getByRole("button", { name: "Next slide" }).click();
  await expect(slides.getByRole("group")).not.toHaveAttribute("aria-label", first!);

  await expect(page.getByRole("heading", { name: "For guardians" })).toBeVisible();
  await expect(page.getByText(/· (Live|Waitlist)$/).first()).toBeVisible();
  const phone = newPhone();
  await page.getByLabel("Mobile number").fill(phone);
  await page.getByRole("button", { name: "Join the waitlist" }).click();
  await expect
    .poll(() => artisan(`echo DB::table('area_waitlist')->where('phone', '+88${phone}')->count();`))
    .toContain("1");
});

test("the fee calculator uses the fees of the platform", async ({ page, baseURL }) => {
  await setLanguage(page, "en", baseURL!);
  await page.goto("/pricing#tutors");
  await expect(page.getByRole("tab", { name: "For tutors" })).toHaveAttribute(
    "aria-selected",
    "true",
  );
  const calculator = page.getByRole("region", { name: "Fee calculator" });
  const fee = calculator.locator("dd").nth(1);
  await calculator.getByRole("button", { name: "৳15,000" }).click();
  await expect(calculator.getByText("the full ৳15,000 is yours")).toBeVisible();
  await expect(fee).not.toHaveText("—");
  const full = await fee.textContent();
  await calculator.getByRole("checkbox", { name: /Trusted/ }).check();
  await expect(fee).not.toHaveText(full!);
  await page.getByRole("tab", { name: "Families abroad" }).click();
  await expect(page).toHaveURL("/pricing#families");
});

test("a contact message reaches the team and is answered", async ({ browser, page, baseURL }) => {
  const phone = newPhone();
  const name = `Karim ${phone}`;
  await setLanguage(page, "en", baseURL!);
  await page.goto("/contact");
  await page.getByRole("button", { name: "Send message" }).click();
  await expect(page.getByLabel("Your name")).toHaveAttribute("aria-invalid", "true");
  await page.getByLabel("Your name").fill(name);
  await page.getByLabel("Mobile number").fill(phone);
  await page.getByLabel("Topic").selectOption("partnership");
  await page.getByLabel("Message").fill("We run a school in Mirpur and look for teachers.");
  await page.getByRole("button", { name: "Send message" }).click();
  await expect(page.getByText("Message sent.")).toBeVisible();

  const admin = await (await browser.newContext({ baseURL })).newPage();
  await setLanguage(admin, "en", baseURL!);
  await logInAsAdmin(admin);
  await admin.goto("/admin/messages");
  const message = admin.getByRole("heading", { name });
  await expect(message).toBeVisible();
  await expect(admin.getByText("We run a school")).toBeVisible();
  await admin.getByRole("button", { name: "Mark as answered" }).first().click();
  await admin.getByRole("dialog").getByLabel(/What was agreed/).fill("Meeting on Sunday");
  await admin.getByRole("dialog").getByRole("button", { name: "Mark as answered" }).click();
  await expect(message).toHaveCount(0);
  await admin.goto("/admin/messages?tab=answered");
  await expect(message).toBeVisible();
  await expect(admin.getByText("Meeting on Sunday").first()).toBeVisible();
  await admin.context().close();
});

test("a report is handled from the profile to the answer", async ({ browser, page, baseURL }) => {
  test.slow();
  const [guardianPhone, tutorPhone] = [newPhone(), newPhone()];
  const tutorName = `Tahmina ${tutorPhone}`;
  createGuardian("Rahima Khatun", guardianPhone);
  const profile = createTutor(tutorName, tutorPhone);
  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, guardianPhone);
  await expect(page).toHaveURL("/guardian");
  await page.goto(profile);
  await page.getByRole("link", { name: "Report this profile" }).click();
  await expect(page.getByRole("paragraph").filter({ hasText: tutorName })).toBeVisible();
  await page.getByLabel("What is it about?").selectOption("safety");
  await page.getByLabel("What happened?").fill("The tutor asked for a class without a guardian.");
  await page.locator('input[type="file"]').setInputFiles(await picture(page, "chat.png"));
  await page.getByRole("button", { name: "Send report" }).click();
  const done = page.getByText("We received your report:");
  await expect(done).toBeVisible();
  const reference = (await done.textContent())!.match(/[A-Z]+-\d+/)![0];

  const admin = await (await browser.newContext({ baseURL })).newPage();
  await setLanguage(admin, "en", baseURL!);
  await logInAsAdmin(admin);
  await admin.goto("/admin/reports");
  await admin.getByRole("link", { name: new RegExp(reference) }).click();
  await expect(admin.getByText("without a guardian")).toBeVisible();
  await admin.getByRole("button", { name: "Add note" }).click();
  await admin.getByLabel("What did you do?").selectOption("called");
  await admin.getByLabel("Note", { exact: true }).fill("Called the tutor");
  await admin.getByRole("button", { name: "Save note" }).click();
  await expect(admin.getByText("Called the tutor")).toBeVisible();
  await admin.getByRole("button", { name: "Suspend account" }).click();
  await admin.getByRole("dialog").getByLabel("Reason").fill("Broke the safety rules");
  await admin.getByRole("dialog").getByRole("button", { name: "Suspend account" }).click();
  await expect(admin.getByRole("dialog")).toBeHidden();
  await admin.getByRole("button", { name: "Resolve and close" }).click();
  await admin.getByLabel("Outcome").selectOption("suspended");
  await admin.getByLabel("Answer to the reporter").fill("We closed this account. Thank you.");
  await admin.getByRole("dialog").getByRole("button", { name: "Resolve and close" }).click();
  await expect(admin.getByRole("dialog")).toBeHidden();
  const address = new URL(admin.url()).pathname;
  await expectToFitPhones(admin, ["/admin", "/admin/reports", address], baseURL!);

  await page.goto("/report");
  await expect(page.getByText("We closed this account. Thank you.")).toBeVisible();
  await page.goto(profile);
  await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();

  await setLanguage(admin, "en", baseURL!);
  await admin.goto("/admin/reports?tab=suspended");
  await admin.getByRole("button", { name: `Open the account of ${tutorName}` }).click();
  await admin.getByRole("dialog").getByRole("button", { name: /Open/ }).click();
  await expect(admin.getByText(tutorName)).toHaveCount(0);
  await admin.context().close();
});

test("admin writes a page, publishes it and deletes it", async ({ page, baseURL }) => {
  test.slow();
  const slug = `tips-${newPhone()}`;
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);
  await page.goto("/admin/pages");
  await page.getByRole("button", { name: "+ New page" }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Page title (Bangla)").fill("পরীক্ষার পরামর্শ");
  await dialog.getByLabel("Page title (English)").fill("Exam tips");
  await dialog.getByLabel("Address").fill(slug);
  await dialog.getByRole("button", { name: "Create page" }).click();
  await expect(page).toHaveURL(/\/admin\/pages\/\d+$/);

  await page.getByRole("button", { name: "+ Add section" }).click();
  const section = page.locator('[aria-label="Section 1"]');
  await section.getByLabel("Heading (English)").fill("Before the exam");
  await section.getByLabel("Heading (Bangla)").fill("পরীক্ষার আগে");
  await section.getByLabel("Text (English)").fill("Sleep **well**.\n\n- Water\n- Pen");
  await section.getByLabel("Text (Bangla)").fill("ভালো করে **ঘুমান**।");
  await page.getByRole("button", { name: "Save draft" }).click();
  await expect(page.getByText("Saved", { exact: true })).toBeVisible();
  await page.goto(`/pages/${slug}`);
  await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();

  await page.goto("/admin/pages");
  await page.getByRole("link", { name: "Exam tips" }).last().click();
  await expect(page).toHaveURL(/\/admin\/pages\/\d+$/);
  const editor = page.url();
  await page.goto(`${editor}/preview`);
  await expect(page.getByRole("heading", { name: "Before the exam" })).toBeVisible();
  await page.goto(editor);
  await page.getByRole("button", { name: "Publish" }).click();
  await expect(page.getByText("Saved", { exact: true })).toBeVisible();
  await page.goto(`/pages/${slug}`);
  await expect(page.getByRole("heading", { name: "Exam tips", level: 1 })).toBeVisible();
  await expect(page.locator("b", { hasText: "well" })).toBeVisible();
  await expectToFitPhones(page, [new URL(editor).pathname, "/admin/pages"], baseURL!);

  await setLanguage(page, "en", baseURL!);
  await page.goto(editor);
  await page.getByRole("button", { name: "Delete page" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Delete page" }).click();
  await expect(page).toHaveURL("/admin/pages");
  await page.goto(`/pages/${slug}`);
  await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible();
});

test("admin adds a question and a banner", async ({ page, baseURL }) => {
  test.slow();
  const mark = newPhone();
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);
  await page.goto("/admin/content/faq");
  await page.getByRole("button", { name: "Add question" }).click();
  await page.getByLabel("Question (English)").fill(`Can I pay twice ${mark}?`);
  await page.getByLabel("Question (Bangla)").fill(`দুবার দেওয়া যায় ${mark}?`);
  await page.getByLabel("Answer (English)").fill("No, once is enough.");
  await page.getByLabel("Answer (Bangla)").fill("না, একবারই যথেষ্ট।");
  await page.getByRole("button", { name: "Save", exact: true }).click();
  await expect(page.getByText(`Can I pay twice ${mark}?`)).toBeVisible();
  await expectToFitPhones(page, ["/admin/content/faq", "/admin/content/team", "/admin/banners"], baseURL!);

  await setLanguage(page, "en", baseURL!);
  await page.goto("/admin/banners");
  await page.locator("label").filter({ hasText: "Find tutors" }).click();
  await page.getByRole("button", { name: "+ New banner" }).click();
  await page.getByLabel("Headline (English)").fill(`Exam season ${mark}`);
  await page.getByLabel("Headline (Bangla)").fill(`পরীক্ষার মৌসুম ${mark}`);
  await expect(page.locator('[aria-label="Preview"]')).toContainText(`Exam season ${mark}`);
  await page.getByRole("button", { name: "Publish" }).click();
  await expect(page.getByRole("button", { name: new RegExp(`^Exam season ${mark}`) })).toBeVisible();
  const id = artisan(
    `echo App\\Models\\Banner::latest('id')->value('id');`,
  ).split(/\s+/).at(-1);
  expect(Number(id)).toBeGreaterThan(0);
  await page.goto("/tutors");
  await expect(page.getByText(`Exam season ${mark}`)).toBeVisible();

  await page.goto("/admin/banners");
  await page.locator("label").filter({ hasText: "Find tutors" }).click();
  await page.getByRole("button", { name: new RegExp(`^Exam season ${mark}`) }).click();
  await page.getByRole("button", { name: "Delete banner" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Delete banner" }).click();
  await expect(page.getByRole("button", { name: new RegExp(`^Exam season ${mark}`) })).toHaveCount(0);
});

test("the public pages fit phones and are described for search engines", async ({
  page,
  baseURL,
  request,
}) => {
  test.slow();
  const paths = [
    "/",
    "/about",
    "/pricing",
    "/pricing#tutors",
    "/contact",
    "/report",
    "/privacy",
    "/terms",
    "/refund-policy",
    "/code-of-conduct",
  ];
  await expectToFitPhones(page, paths, baseURL!);
  for (const path of paths) {
    await page.goto(path);
    await expect(page.locator("h1:visible")).toHaveCount(1);
    await expect(page.locator('meta[name="description"]').first()).toHaveAttribute("content", /.{20}/);
  }
  const robots = await (await request.get("/robots.txt")).text();
  expect(robots).toContain("Disallow: /admin");
  const sitemap = await (await request.get("/sitemap.xml")).text();
  expect(sitemap).toContain("/refund-policy");
  expect((await request.get("/share.png")).status()).toBe(200);
});
