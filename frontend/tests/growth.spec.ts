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

test("staff follow money, adverts and people", async ({ browser, page, baseURL }) => {
  test.slow();
  const [tutorPhone, visitorPhone] = [newPhone(), newPhone()];
  const tutorName = `Tania Sultana ${tutorPhone}`;
  const campaign = `Leaflets ${tutorPhone}`;
  createTutor(tutorName, tutorPhone);
  await setLanguage(page, "en", baseURL!);
  await logInAsAdmin(page);
  await expect(page.getByRole("heading", { name: "Revenue and cost" })).toBeVisible();

  await page.goto("/admin/finance?tab=expenses");
  await page.getByRole("button", { name: "+ Add an expense" }).click();
  await page.getByLabel("Category").selectOption("marketing");
  await page.getByLabel("For which channel?").selectOption("partner");
  await page.getByLabel("What for?").fill(campaign);
  await page.getByLabel("Amount (৳)").fill("1250.50");
  await page.getByRole("button", { name: "Save" }).click();
  const expense = page.getByRole("row", { name: new RegExp(campaign) });
  await expect(expense).toContainText("৳1,250.50");
  await page.getByRole("link", { name: "Transactions" }).click();
  await expect(page.getByRole("row", { name: new RegExp(campaign) })).toContainText("− ৳1,250.50");
  await page.getByRole("link", { name: "Overview" }).click();
  await expect(page.getByRole("heading", { name: "Profit and loss" })).toBeVisible();

  await page.goto("/admin/marketing");
  await page.getByRole("button", { name: "+ New campaign" }).click();
  await page.getByLabel("Kind").selectOption("sms");
  await page.getByRole("button", { name: "How many people?" }).click();
  await expect(page.getByRole("dialog").getByRole("status")).toContainText(/people|person|Nobody/);
  await page.getByLabel("Kind").selectOption("link");
  await page.getByLabel("Name", { exact: true }).fill(campaign);
  await page.getByLabel("Page it opens").fill("/become-a-tutor");
  await page.getByLabel("Channel", { exact: true }).selectOption("partner");
  await page.getByLabel("Status").selectOption("false");
  await page.getByRole("button", { name: "Save" }).click();
  const link = await page.getByLabel(`Link of ${campaign}`, { exact: true }).inputValue();

  // Somebody opens the advert, looks around and registers later.
  const visitorContext = await browser.newContext({ baseURL });
  const visitor = await visitorContext.newPage();
  await setLanguage(visitor, "en", baseURL!);
  const { pathname, search } = new URL(link);
  await visitor.goto(pathname + search);
  await visitor.goto("/tutors");
  await register(visitor, { role: "Tutor", name: "Sumaiya Islam", phone: visitorPhone });
  await visitorContext.close();
  await page.reload();
  const card = page.getByRole("listitem").filter({ hasText: campaign });
  await expect(card.getByText("1 person joined")).toBeVisible();

  // The search works from the keyboard alone.
  await page.keyboard.press("Control+k");
  await page.keyboard.type(tutorPhone);
  await expect(page.getByRole("link", { name: tutorName })).toBeVisible();
  await page.keyboard.press("ArrowDown");
  await page.keyboard.press("Enter");
  await expect(page).toHaveURL(/\/admin\/tutors\?user=\d+/);
  await expect(page.getByRole("link", { name: `+88${tutorPhone}` })).toBeVisible();

  await expectToFitPhones(page, ["/admin", "/admin/finance", "/admin/finance?tab=transactions", "/admin/finance?tab=expenses", "/admin/marketing"], baseURL!);
});

test("a guardian invites a friend and says no to offers", async ({ browser, page, baseURL }) => {
  test.slow();
  const [guardianPhone, friendPhone] = [newPhone(), newPhone()];
  createGuardian("Farhana Akter", guardianPhone);
  await setLanguage(page, "en", baseURL!);
  await page.goto("/login");
  await logIn(page, guardianPhone);
  await page.getByRole("link", { name: "Invite friends" }).click();
  await expect(page.getByText("Nobody joined with your link yet")).toBeVisible();
  const link = new URL(await page.getByLabel("Your link", { exact: true }).inputValue());

  const friendContext = await browser.newContext({ baseURL });
  const friend = await friendContext.newPage();
  await setLanguage(friend, "en", baseURL!);
  await friend.goto(link.pathname + link.search);
  await register(friend, { role: "Guardian", name: "Rafiq Ahmed", phone: friendPhone });
  await friendContext.close();
  await page.reload();
  await expect(page.getByText("Rafiq", { exact: true })).toBeVisible();
  await expect(page.getByText("No tuition yet")).toBeVisible();

  await page.goto("/notifications");
  const offers = page.getByRole("switch", { name: "News and offers by SMS" });
  await expect(offers).toBeChecked();
  await offers.uncheck({ force: true });
  await expect
    .poll(() => artisan(`echo App\\Models\\User::firstWhere('phone', '+88${guardianPhone}')->offers_by_sms ? 'yes' : 'no';`))
    .toBe("no");
  await expectToFitPhones(page, ["/refer", "/notifications"], baseURL!);
});
