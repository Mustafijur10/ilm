import { expect, test, type Page } from "@playwright/test";
import { artisan, createTutor, expectToFitPhones, logIn, logInAsAdmin, newPhone, setLanguage } from "./helpers";
import { weakNetwork } from "./weak-network";

// Set VIDEO_DRIVER=livekit and the LIVEKIT_ values to test picture and sound too.
// "livekit-server --dev" is enough. Without it the room is tested without video.
const VIDEO = process.env.VIDEO_DRIVER === "livekit";

test.use({
  permissions: ["camera", "microphone"],
  launchOptions: { args: ["--use-fake-device-for-media-stream", "--use-fake-ui-for-media-stream"] },
});

const enter = async (page: Page, phone: string, home: string, baseURL: string) => {
  await setLanguage(page, "en", baseURL);
  await page.goto("/login");
  await logIn(page, phone);
  await expect(page).toHaveURL(home);
};

/** How many pictures of a video were shown until now. */
const framesOf = (page: Page, name: string) =>
  page
    .locator(`video[aria-label="${name}"]`)
    .first()
    .evaluate((video: HTMLVideoElement) => video.getVideoPlaybackQuality().totalVideoFrames);

/** Waits until a video shows a real picture. */
const expectPicture = (page: Page, name: string) =>
  expect
    .poll(
      () =>
        page
          .locator(`video[aria-label="${name}"]`)
          .first()
          .evaluate((video: HTMLVideoElement) => video.videoWidth)
          .catch(() => 0),
      { timeout: 25_000 },
    )
    .toBeGreaterThan(0);

test("a lesson runs in the live room and fills the attendance", async ({ browser, page, baseURL }) => {
  test.slow();
  const [teacherPhone, phone, absent] = [newPhone(), newPhone(), newPhone()];
  createTutor("Farhana Islam", teacherPhone);
  const [classroom, lesson] = artisan(`$user = App\\Models\\User::firstWhere('phone', '+88${teacherPhone}');
    $c = App\\Models\\Classroom::factory()->create(['title' => 'Physics live batch', 'tutor_profile_id' => $user->tutorProfile->id]);
    $s = $c->sessions()->create(['starts_at' => now()->startOfMinute(), 'minutes' => 60, 'topic' => 'Work and energy', 'is_planned' => false]);
    foreach (['${phone}' => 'Rafi Hasan', '${absent}' => 'Mim Akter'] as $p => $name) {
      $u = App\\Models\\User::factory()->withRole(App\\Domain\\Accounts\\Enums\\Role::Student)->create(['phone' => '+88'.$p, 'name' => $name]);
      $c->enrolments()->create(['user_id' => $u->id, 'student_name' => $name, 'status' => 'active', 'joined_at' => now()->subWeek(), 'paid_until' => now()->addWeeks(3)]);
    } echo $c->id.' '.$s->id;`)
    .split(/\s+/)
    .slice(-2);

  const network = VIDEO ? await weakNetwork(page) : null;
  await enter(page, phone, "/student", baseURL!);
  await page.getByRole("link", { name: "Enter class" }).click();
  await expect(page).toHaveURL(new RegExp(`/room/class/${lesson}`));
  const room = page.url().replace(baseURL!, "");
  await page.getByRole("button", { name: "Join the class" }).click();
  await expect(page.getByRole("heading", { name: "Your teacher will be here soon" })).toBeVisible();

  const teacherContext = await browser.newContext({ baseURL });
  const teacher = await teacherContext.newPage();
  await enter(teacher, teacherPhone, "/teacher", baseURL!);
  await teacher.goto(`/room/class/${lesson}`);
  await teacher.getByRole("button", { name: "Start the class" }).click();
  await expect(teacher.getByRole("button", { name: "End class" })).toBeVisible();

  // The student goes in without another click.
  await expect(page.getByRole("button", { name: "Raise hand" })).toBeVisible();
  await expect(teacher.getByRole("list", { name: "Students in the room" })).toContainText("Rafi Hasan", { timeout: 30_000 });

  await teacher.getByLabel("Message", { exact: true }).fill("Write down the formula.");
  await teacher.getByRole("button", { name: "Send" }).click();
  await expect(page.getByRole("log")).toContainText("Write down the formula.");
  await page.getByLabel("Message", { exact: true }).fill("Is it the angle with the ground?");
  await page.getByRole("button", { name: "Send" }).click();
  await expect(teacher.getByRole("log")).toContainText("Is it the angle");

  await page.getByRole("button", { name: "Raise hand" }).click();
  await teacher.getByRole("tab", { name: /^Attendance/ }).click();
  await teacher.getByRole("button", { name: "Take down the hand of Rafi Hasan" }).click();
  await expect(page.getByRole("button", { name: "Raise hand" })).toHaveAttribute("aria-pressed", "false");

  if (VIDEO) {
    await teacher.getByRole("button", { name: "Camera", exact: true }).click();
    await expectPicture(page, "Farhana Islam");
    await page.getByRole("button", { name: "Microphone" }).click();
    await page.getByRole("button", { name: "Camera", exact: true }).click();
    await expectPicture(teacher, "Rafi Hasan");
    await teacher.getByRole("button", { name: "Mute Rafi Hasan" }).click();
    await expect(page.getByRole("button", { name: "Microphone" })).toHaveAttribute("aria-pressed", "false");
  }
  await teacher.getByRole("button", { name: "Whiteboard" }).click();
  const canvas = (await teacher.getByLabel("Whiteboard", { exact: true }).last().boundingBox())!;
  await teacher.mouse.move(canvas.x + 60, canvas.y + 60);
  await teacher.mouse.down();
  await teacher.mouse.move(canvas.x + 260, canvas.y + 160, { steps: 6 });
  await teacher.mouse.up();
  if (VIDEO) {
    await expectPicture(page, "Shared screen");
    // Slow internet: the shared screen stays, cameras go.
    await page.getByRole("button", { name: "Save data: no cameras" }).click();
    await expect(page.locator('video[aria-label="Farhana Islam"]')).toHaveCount(0);
    await expectPicture(page, "Shared screen");

    // A camera switched on later stays out too.
    const camera = teacher.getByRole("button", { name: "Camera", exact: true });
    await camera.click();
    await expect(camera).toHaveAttribute("aria-pressed", "false");
    await camera.click();
    await expect(camera).toHaveAttribute("aria-pressed", "true");
    await page.waitForTimeout(3_000);
    await expect(page.locator('video[aria-label="Farhana Islam"]')).toHaveCount(0);

    // A weak phone connection: 250 kbit/s, 3% of the packets lost, 100 ms each way.
    await page.getByRole("button", { name: "Save data: no cameras" }).click();
    await expectPicture(page, "Farhana Islam");
    const usual = await network!.measure(6);
    network!.limit({ kilobits: 250, delay: 100, loss: 0.03 });
    await page.waitForTimeout(12_000);
    const before = await framesOf(page, "Farhana Islam");
    const weak = await network!.measure(10);
    const perSecond = ((await framesOf(page, "Farhana Islam")) - before) / 10;
    console.log(`Usual ${usual.toFixed(0)} kbit/s; weak ${weak.toFixed(0)} kbit/s, ${perSecond.toFixed(1)} pictures per second`);
    expect(usual).toBeGreaterThan(50);
    expect(weak).toBeLessThan(260);
    expect(perSecond).toBeGreaterThan(2);

    // Almost no internet for a while: the student stays in the room and the picture comes back.
    network!.limit({ kilobits: 15, delay: 300, loss: 0.2 });
    await page.waitForTimeout(12_000);
    network!.limit(null);
    await expect.poll(() => framesOf(page, "Farhana Islam").catch(() => 0), { timeout: 40_000 }).toBeGreaterThan(before);
    const back = await framesOf(page, "Farhana Islam");
    await expect.poll(() => framesOf(page, "Farhana Islam").catch(() => 0), { timeout: 40_000 }).toBeGreaterThan(back + 20);
    await teacher.getByRole("tab", { name: /^Chat/ }).click();
    await page.getByLabel("Message", { exact: true }).fill("My internet is back.");
    await page.getByRole("button", { name: "Send" }).click();
    await expect(teacher.getByRole("log")).toContainText("My internet is back.");
    network!.close();
  }
  if (process.env.SHOTS) {
    await teacher.screenshot({ path: `${process.env.SHOTS}/room-teacher.png` });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: `${process.env.SHOTS}/room-student.png`, fullPage: true });
  }

  // Five minutes in the room make a student present.
  artisan(`App\\Models\\ClassAttendance::where('class_session_id', ${lesson})->update(['seconds' => 299]);`);
  await expect
    .poll(() => artisan(`echo App\\Models\\ClassAttendance::where('class_session_id', ${lesson})->where('is_present', true)->count();`), { timeout: 40_000 })
    .toMatch(/1$/);

  await expectToFitPhones(page, [room], baseURL!);
  await teacher.getByRole("button", { name: "End class" }).click();
  await teacher.getByRole("dialog").getByRole("button", { name: "End class" }).click();
  await expect(teacher).toHaveURL(`/teacher/classrooms/${classroom}`);
  await teacher.getByRole("tab", { name: "Lessons" }).click();
  await expect(teacher.getByText("Work and energy · 1 present")).toBeVisible();
  await expect(page.getByRole("heading", { name: "This lesson is over" })).toBeVisible();
  await teacherContext.close();
});

test("a teacher gets the monthly payout", async ({ browser, page, baseURL }) => {
  test.slow();
  const [phone, name] = [newPhone(), `Nusrat ${newPhone()}`];
  createTutor(name, phone);
  await enter(page, phone, "/teacher", baseURL!);
  await page.goto("/teacher/earnings");
  await page.getByLabel("Name of the account holder").fill("Nusrat Jahan");
  await page.getByLabel("Personal wallet number").fill(phone);
  await page.getByLabel("Your ILM password").fill("password1");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(page.getByText("Money goes to")).toBeVisible();

  const day = `20${30 + Math.floor(Math.random() * 60)}-0${1 + Math.floor(Math.random() * 9)}-01`;
  artisan(`$id = App\\Models\\User::firstWhere('phone', '+88${phone}')->id;
    app(App\\Domain\\Payments\\Ledger::class)->post('payment', 'test:'.$id, 'BDT', [
      [App\\Domain\\Payments\\Account::Bkash, 150000, null], [App\\Domain\\Payments\\Account::TeacherShare, -135000, $id], [App\\Domain\\Payments\\Account::ClassIncome, -15000, null]]);
    app(App\\Domain\\Payments\\Payouts::class)->prepare(Carbon\\CarbonImmutable::parse('${day}'));`);
  await page.reload();
  await expect(page.getByText("৳1,350").first()).toBeVisible();

  const staffContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  await setLanguage(staff, "en", baseURL!);
  await logInAsAdmin(staff);
  await staff.goto("/admin/payments?tab=payouts");
  const row = staff.getByRole("row").filter({ hasText: name });
  await expect(row).toContainText("৳1,350");
  await row.getByRole("button", { name: /^Hold/ }).click();
  await staff.getByLabel(/^Why/).fill("Checking a report");
  await staff.getByRole("dialog").getByRole("button", { name: "Hold" }).click();
  await row.getByRole("button", { name: /^Release/ }).click();
  await expect(row.getByRole("button", { name: /^Hold/ })).toBeVisible();
  await staff.getByRole("button", { name: /^Approve \d+/ }).click();
  await staff.getByRole("dialog").getByRole("button", { name: /^Approve/ }).click();
  await row.getByRole("button", { name: /^Sent/ }).click();
  await staff.getByRole("dialog").getByRole("button", { name: "Sent" }).click();
  await expect(row).toContainText("Paid");
  await expectToFitPhones(staff, ["/admin/payments?tab=payouts"], baseURL!);
  await expectToFitPhones(page, ["/teacher/earnings"], baseURL!);
  await expect(page.getByRole("cell", { name: "Paid", exact: true })).toBeVisible();
  await staffContext.close();
});
