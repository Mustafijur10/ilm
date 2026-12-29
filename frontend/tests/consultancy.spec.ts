import { expect, test, type Page } from "@playwright/test";
import { artisan, enterCode, expectToFitPhones, logIn, logInAsAdmin, newPhone, picture, setLanguage } from "./helpers";

const VIDEO = process.env.VIDEO_DRIVER === "livekit";

test.use({
  permissions: ["camera", "microphone"],
  launchOptions: { args: ["--use-fake-device-for-media-stream", "--use-fake-ui-for-media-stream"] },
});

const say = async (page: Page, text: string) => {
  await page.getByLabel("Message", { exact: true }).fill(text);
  await page.getByRole("button", { name: "Send" }).click();
};

test("an expert registers, sends papers and is verified by staff", async ({ browser, page, baseURL }) => {
  test.slow();
  const phone = newPhone();
  const name = `Dr. Nusrat Ara ${phone.slice(-4)}`;
  await setLanguage(page, "en", baseURL!);
  await page.goto("/consultancy");
  await page.getByRole("link", { name: "Join as a consultant" }).click();
  await expect(page).toHaveURL("/register?as=consultant");
  await expect(page.getByRole("radio", { name: /^Consultant/ })).toBeChecked();
  await expect(page.getByLabel("City")).toBeHidden();
  await page.getByLabel("Full name").fill(name);
  await page.getByRole("textbox", { name: "Mobile number" }).fill(phone);
  await page.getByLabel("Password", { exact: true }).fill("secret123");
  await page.getByLabel("Confirm password").fill("secret123");
  await page.getByRole("checkbox").check();
  await page.getByRole("button", { name: "Create account" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, phone);
  await expect(page).toHaveURL("/consultant");
  await page.getByRole("link", { name: "Complete my profile" }).click();

  await page.getByRole("button", { name: "Send for checking" }).click();
  await expect(page.getByText("Fill in your profile and your weekly times first.")).toBeVisible();
  await page.getByLabel("Category").selectOption({ label: "Mental health" });
  await expect(page.getByText("ILM keeps 12% of each session.")).toBeVisible();
  await page.getByLabel("Gender").selectOption("female");
  await page.getByLabel("Title and experience").fill("Clinical psychologist, M.Phil");
  await page.getByLabel("What you help with").fill("Anxiety, exam stress, teenagers");
  await page.getByLabel("Introduce yourself to clients").fill("I have worked with students and families for ten years.");
  await page.getByLabel("Fee for a full session (৳)").fill("1200");
  await page.getByLabel("Length of a full session").selectOption("50");
  await page.getByRole("button", { name: "Save", exact: true }).click();
  await expect(page.getByText("Saved")).toBeVisible();

  await page.getByRole("button", { name: "+ Add a time" }).click();
  await page.getByRole("button", { name: "+ Add a time" }).click();
  await page.getByRole("button", { name: "Save times" }).click();
  await expect(page.getByText("Saved")).toHaveCount(2);

  await page.getByLabel("Kind").selectOption("licence");
  await page.getByLabel("Name of the paper").fill("Clinical psychology licence");
  await page.getByLabel("Number (optional)").fill("CP-1204");
  await page.locator('input[type="file"]').setInputFiles(await picture(page, "licence.png"));
  await page.getByRole("button", { name: "Add paper" }).click();
  await expect(page.getByText("Clinical psychology licence")).toBeVisible();
  await page.getByRole("button", { name: "Send for checking" }).click();
  await expect(page.getByText("Being checked")).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/consultancy?tab=consultants&status=review");
  await staff.getByRole("link", { name: `Open ${name}` }).click();
  const file = await staff.getByRole("link", { name: "See the file Clinical psychology licence" }).getAttribute("href");
  expect((await staff.request.get(file!)).headers()["content-type"]).toContain("image/");
  await staff.getByRole("button", { name: "Verify" }).click();
  await staff.getByRole("dialog").getByRole("button", { name: "Verify" }).click();
  await expect(staff.getByRole("button", { name: "Pause" })).toBeVisible();

  await staff.goto("/admin/consultancy?tab=categories");
  await staff.getByRole("button", { name: "Change Mental health" }).click();
  await staff.getByLabel("Commission (%)").fill("90");
  await staff.getByRole("dialog").getByRole("button", { name: "Save" }).click();
  await expect(staff.getByLabel("Commission (%)")).toHaveAttribute("aria-invalid", "true");
  await staff.getByLabel("Commission (%)").fill("12");
  await staff.getByRole("dialog").getByRole("button", { name: "Save" }).click();
  await expect(staff.getByRole("dialog")).toBeHidden();
  await staff.goto("/admin/consultancy?tab=rules");
  await staff.getByRole("button", { name: "Save", exact: true }).click();
  await expect(staff.getByText("Saved")).toBeVisible();

  await page.goto("/consultancy?category=mental-health&gender=female");
  await expect(page.getByRole("article").filter({ hasText: name })).toContainText("Licence verified");
  await expectToFitPhones(page, ["/consultant", "/consultant/profile", "/consultant/earnings", "/register?as=consultant"], baseURL!);
  await expectToFitPhones(
    staff,
    ["bookings", "consultants", "categories", "cases", "rules"].map((tab) => `/admin/consultancy?tab=${tab}`),
    baseURL!,
  );
  await staffContext.close();
});

test("a visitor books an expert, meets in the private room and gets a plan", async ({ browser, page, baseURL }) => {
  test.slow();
  const [phone, expertPhone] = [newPhone(), newPhone()];
  const expertName = `Farzana Ahmed ${expertPhone.slice(-4)}`;
  const slug = artisan(`$user = App\\Models\\User::factory()->withRole(App\\Domain\\Accounts\\Enums\\Role::Consultant)
    ->create(['name' => '${expertName}', 'phone' => '+88${expertPhone}', 'gender' => 'female']);
    echo App\\Models\\Consultant::factory()->for($user)->create()->slug;`)
    .split(/\s+/)
    .at(-1)!;

  await setLanguage(page, "en", baseURL!);
  await page.goto(`/consultancy?expert=${slug}`);
  const panel = page.getByRole("region", { name: "Book a session" });
  await panel.getByRole("button", { name: "Pay & confirm booking" }).click();
  await expect(panel.getByText("Choose a time")).toBeVisible();
  await panel.getByRole("radio", { name: /^Short session/ }).check({ force: true });
  await expect(panel.getByText("৳600", { exact: true })).toBeVisible();
  await panel.getByRole("group", { name: "Date" }).getByRole("radio").nth(2).check({ force: true });
  await panel.getByRole("group", { name: /^Time/ }).getByRole("radio").first().check({ force: true });
  await panel.getByLabel("What would you like to discuss?").fill("Which group should I choose after SSC?");
  await panel.getByLabel("Your name").fill("Rafi Hasan");
  await panel.getByLabel("Mobile number").fill(phone);
  await panel.getByRole("checkbox").check();
  await panel.getByRole("button", { name: "Pay & confirm booking" }).click();
  await expect(page).toHaveURL("/verify");
  await enterCode(page, phone);
  await expect(page).toHaveURL(/\/checkout\/ILM-\d+$/);
  await expect(page.getByText(/^We hold this time for you until/)).toBeVisible();
  await page.getByRole("checkbox", { name: /I agree/ }).check();
  await page.getByRole("button", { name: "Pay ৳600" }).click();
  await page.getByRole("link", { name: "Pay successfully" }).click();
  await expect(page.getByRole("heading", { name: "Payment successful" })).toBeVisible();

  // The login came by SMS; the client replaces the password in the usual way.
  artisan(`App\\Models\\User::firstWhere('phone', '+88${phone}')->forceFill(['password' => 'password1', 'must_change_password' => false])->save();`);
  await page.context().clearCookies();
  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, phone);
  await expect(page).toHaveURL("/student");
  await page.getByRole("link", { name: "My consultations" }).first().click();
  await expect(page.getByText("Which group should I choose after SSC?")).toBeVisible();
  await page.getByRole("button", { name: /^Move the session/ }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByRole("group", { name: "Date" }).getByRole("radio").nth(3).check({ force: true });
  await dialog.getByRole("group", { name: /^Time/ }).getByRole("radio").nth(1).check({ force: true });
  await dialog.getByRole("button", { name: "Move the session" }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(/^Moved from/)).toBeVisible();

  const id = artisan(`$b = App\\Models\\ConsultBooking::whereRelation('user', 'phone', '+88${phone}')->firstOrFail();
    $b->update(['starts_at' => now()->subMinute()->startOfMinute()]); echo $b->id;`)
    .split(/\s+/)
    .at(-1)!;
  const expertContext = await browser.newContext({ baseURL });
  const expert = await expertContext.newPage();
  await setLanguage(expert, "en", baseURL!);
  await expert.goto("/login");
  await logIn(expert, expertPhone);
  await expect(expert).toHaveURL("/consultant");
  await expert.getByRole("link", { name: "Enter the room" }).click();
  await expect(expert).toHaveURL(`/room/consult/${id}`);
  await expert.getByRole("button", { name: "Enter the room" }).click();
  await expect(expert.getByText("Not here yet")).toBeVisible();

  await page.reload();
  await page.getByRole("link", { name: "Enter the room" }).click();
  await expect(page.getByText("The other person is here and waits for you.")).toBeVisible();
  await page.getByRole("button", { name: "Enter the room" }).click();
  await expect(expert.getByText("Is here")).toBeVisible({ timeout: 30_000 });
  await say(expert, "Hello Rafi, which subjects do you enjoy?");
  await expect(page.getByRole("log")).toContainText("which subjects do you enjoy", { timeout: 25_000 });
  await say(page, "Physics and maths.");
  await expect(expert.getByRole("log")).toContainText("Physics and maths.", { timeout: 25_000 });
  if (VIDEO) {
    await expert.getByRole("button", { name: "Camera", exact: true }).click();
    await expect
      .poll(
        () =>
          page
            .locator(`video[aria-label="${expertName}"]`)
            .evaluate((video: HTMLVideoElement) => video.videoWidth)
            .catch(() => 0),
        { timeout: 25_000 },
      )
      .toBeGreaterThan(0);
  }
  await expectToFitPhones(page, [`/room/consult/${id}`], baseURL!);
  await setLanguage(page, "en", baseURL!);
  await expert.getByRole("button", { name: "End session" }).click();
  await expert.getByRole("dialog").getByRole("button", { name: "End session" }).click();
  await expect(expert).toHaveURL(`/consultant/bookings/${id}`);
  await expert.getByLabel("My private note").fill("Strong in maths. Parents want medical.");
  await expert.getByLabel("Plan for the client").fill("Choose science. Practise physics twice a week.");
  await expert.getByRole("button", { name: "Save" }).click();
  await expect(expert.getByText("Saved")).toBeVisible();

  await page.goto("/consultations");
  await expect(page.getByText("Choose science. Practise physics twice a week.")).toBeVisible();
  await expect(page.getByText("Parents want medical")).toHaveCount(0);
  await page.getByRole("button", { name: /^Rate the session with/ }).click();
  await page.getByRole("radio", { name: /Very good/ }).check();
  await page.getByRole("dialog").getByRole("button", { name: "Send" }).click();
  await expect(page.getByRole("dialog")).toBeHidden();
  await page.getByRole("button", { name: /^Report a problem with/ }).click();
  await page.getByLabel("What happened?").selectOption("expert_late");
  await page.getByRole("button", { name: "Send to our team" }).click();
  await expect(page.getByText(/^You reported: The expert was late/)).toBeVisible();

  await expectToFitPhones(page, [`/consultancy?expert=${slug}`, "/consultations"], baseURL!);
  await expectToFitPhones(expert, ["/consultant", `/consultant/bookings/${id}`], baseURL!);

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/consultancy?tab=cases");
  await expectToFitPhones(staff, ["/admin/consultancy?tab=cases"], baseURL!);
  await setLanguage(staff, "en", baseURL!);
  await staff.reload();
  await staff.getByRole("button", { name: /^Decide the case/ }).first().click();
  await staff.getByLabel("Refund (৳, empty for none)").fill("200");
  await staff.getByLabel("Answer").fill("We send back ৳200 for the lost time.");
  await staff.getByRole("dialog").getByRole("button", { name: "Decide" }).click();
  await expect(staff.getByText("We send back ৳200 for the lost time.")).toBeVisible();
  await staffContext.close();
  await expertContext.close();
});
