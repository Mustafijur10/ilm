import { expect, test } from "@playwright/test";
import {
  artisan,
  createGuardian,
  createTutor,
  expectToFitPhones,
  logIn,
  logInAsAdmin,
  newPhone,
  setLanguage,
} from "./helpers";

test("a tuition goes from the offer to a paid fee and a review", async ({ browser, page, baseURL }) => {
  test.slow();
  const [guardianPhone, tutorPhone] = [newPhone(), newPhone()];
  const tutorName = `Nusrat Jahan ${tutorPhone}`;
  createGuardian("Farhana Akter", guardianPhone);
  const profile = createTutor(tutorName, tutorPhone);
  const id = artisan(`$g = App\\Models\\User::firstWhere('phone', '+88${guardianPhone}');
    $t = App\\Models\\User::firstWhere('phone', '+88${tutorPhone}')->tutorProfile;
    $r = App\\Models\\Requirement::factory()->forSubjects('Physics')->create(['guardian_id' => $g->id, 'status' => 'demo']);
    $r->applications()->create(['tutor_profile_id' => $t->id, 'status' => 'shortlisted', 'source' => 'tutor', 'match_percent' => 90]);
    echo $r->id;`)
    .split(/\s+/)
    .at(-1);

  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, guardianPhone);
  await expect(page).toHaveURL("/guardian");
  await page.goto(`/guardian/requirements/${id}`);
  await page.getByRole("button", { name: `Start with ${tutorName}` }).click();
  await page.getByLabel("Monthly salary (৳)").fill("7000");
  await page.getByRole("button", { name: "Send to tutor" }).click();
  await expect(page.getByRole("dialog")).toBeHidden();

  const tutorContext = await browser.newContext({ baseURL });
  const tutor = await tutorContext.newPage();
  await setLanguage(tutor, "en", baseURL!);
  await tutor.goto("/login");
  await logIn(tutor, tutorPhone);
  await expect(tutor).toHaveURL("/teacher");
  await tutor.goto("/teacher/placements");
  await expect(tutor.getByText("Salary ৳7,000 a month · one-time fee ৳1,750")).toBeVisible();
  await tutor.getByRole("button", { name: "Accept and start" }).click();
  await expect(tutor.getByText("Running")).toBeVisible();

  // Forty days later nobody has paid.
  artisan(`App\\Models\\Placement::where('requirement_id', ${id})->update(['starts_on' => now()->subDays(40)->toDateString()]);
    app(App\\Domain\\Placements\\PlacementFees::class)->runDay();`);
  await tutor.goto("/teacher/dues");
  await expect(tutor.getByRole("cell", { name: "Overdue" })).toBeVisible();
  await expectToFitPhones(tutor, ["/teacher/dues", "/teacher/placements"], baseURL!);
  await tutor.goto("/teacher/dues");
  await tutor.getByRole("button", { name: /^Pay now/ }).click();
  await tutor.getByRole("checkbox", { name: /I agree/ }).check();
  await tutor.getByRole("button", { name: "Pay ৳1,750" }).click();
  await tutor.getByRole("link", { name: "Pay successfully" }).click();
  await expect(tutor.getByRole("heading", { name: "Payment successful" })).toBeVisible();
  await tutor.getByRole("link", { name: "Continue" }).click();
  await expect(tutor.getByRole("cell", { name: "Paid" })).toBeVisible();
  await tutorContext.close();

  await page.goto("/guardian/placements");
  await page.getByRole("button", { name: `Review ${tutorName}` }).click();
  await page.getByLabel("Rating").selectOption("4");
  await page.getByLabel("What should other guardians know?").fill("Patient and always on time.");
  await page.getByRole("button", { name: "Publish review" }).click();
  await expect(page.getByText("Patient and always on time.")).toBeVisible();
  await page.goto(profile);
  await expect(page.getByText("Farhana A.")).toBeVisible();
  await expectToFitPhones(page, ["/guardian/placements", profile], baseURL!);
});

test("staff check the first week and decide about a fee", async ({ page, baseURL }) => {
  test.slow();
  const phone = newPhone();
  createTutor(`Rafiul Hasan ${phone}`, phone);
  artisan(`$p = App\\Models\\Placement::factory()->startedDaysAgo(9)->create(
      ['tutor_profile_id' => App\\Models\\User::firstWhere('phone', '+88${phone}')->tutorProfile->id]);
    $p->feeReviews()->create(['reason' => 'not_paid', 'status' => 'open']);`);
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);
  await page.goto(`/admin/placements?search=${phone}`);
  const row = page.getByRole("row").filter({ hasText: phone });
  await row.getByRole("button", { name: /^Week-1 check/ }).click();
  await page.getByRole("button", { name: "Save call" }).click();
  await expect(row).toContainText("Going well");
  await row.getByRole("button", { name: "Show numbers" }).click();
  await expect(row.getByRole("link", { name: `+88${phone}` })).toBeVisible();
  await row.getByRole("button", { name: /^Decide fee/ }).click();
  await page.getByLabel("Answer to the tutor").fill("The guardian did not pay.");
  await page.getByRole("dialog").getByRole("button", { name: "Decide fee" }).click();
  await expect(row).toContainText("Waived");
  await expectToFitPhones(page, ["/admin/placements"], baseURL!);
});
