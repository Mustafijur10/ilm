import { getLocale, getTranslations } from "next-intl/server";
import { JsonLd } from "@/components/json-ld";
import { ButtonLink } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import {
  getItems,
  getPricing,
  type Faq,
  type PageContent,
  type PublicPricing,
  type Section,
} from "@/lib/content";
import { formatMoney, formatNumber } from "@/lib/format";
import { getSite } from "@/lib/site";
import { FeeCalculator, type Quote } from "./fee-calculator";
import { CallToAction, Eyebrow, SectionTitle } from "./parts";
import { PricingTabs } from "./pricing-tabs";
import { RichText } from "./rich-text";

const PLANS = [
  "self",
  "matching-basic",
  "matching-plus",
  "matching-care",
  "academy-2-days",
  "academy-3-days",
  "academy-5-days",
] as const;
type Plan = (typeof PLANS)[number];
const FAVOURITES: Plan[] = ["matching-plus", "academy-3-days"];
const POINTS = [1, 2, 3, 4, 5] as const;

async function PlanCard({
  plan,
  name,
  price,
  per,
  href,
  values,
}: {
  plan: Plan;
  name: string;
  price: string;
  per: string;
  href: string;
  values: Record<string, string>;
}) {
  const t = await getTranslations("pricingPage");
  const best = FAVOURITES.includes(plan);
  return (
    <li
      className={cn(
        // The cards share their rows, so the buttons stay in one line.
        "row-span-5 grid grid-rows-subgrid gap-4 rounded-3xl p-6",
        best
          ? "bg-brand-dark text-white shadow-[0_24px_50px_rgba(11,40,38,0.22)] ring-2 ring-brand-amber"
          : "border border-line bg-surface",
      )}
    >
      <div className="flex min-h-6 items-center justify-between gap-2">
        <h3 className="text-[17px] font-extrabold">{name}</h3>
        {best && (
          <span className="rounded-full bg-brand-amber px-2.5 py-1 text-[11px] font-extrabold text-brand-dark">
            {t("best")}
          </span>
        )}
      </div>
      <p>
        <span className="text-[40px] leading-none font-extrabold tracking-[-0.03em]">{price}</span>{" "}
        <span className={cn("text-sm", best ? "text-[#a7bdb8]" : "text-muted")}>{per}</span>
      </p>
      <p className={cn("text-sm leading-normal", best ? "text-[#a7bdb8]" : "text-muted")}>
        {t(`plans.${plan}.text`, values)}
      </p>
      <ButtonLink href={href} variant={best ? "accent" : "outline"}>
        {t(`plans.${plan}.button`)}
      </ButtonLink>
      <ul
        className={cn(
          "flex flex-col gap-2.5 border-t pt-4 text-sm leading-snug",
          best ? "border-[#1f4541]" : "border-line",
        )}
      >
        {POINTS.filter((n) => t.has(`plans.${plan}.points.${n}`)).map((n) => (
          <li key={n} className="flex gap-2.5">
            <span
              aria-hidden="true"
              className={cn("font-extrabold", best ? "text-brand-mint" : "text-primary")}
            >
              ✓
            </span>
            {t(`plans.${plan}.points.${n}`, values)}
          </li>
        ))}
      </ul>
    </li>
  );
}

async function TutorFees({ pricing }: { pricing: PublicPricing }) {
  const [t, locale] = await Promise.all([getTranslations("pricingPage"), getLocale()]);
  const quote = await apiAsVisitor<{ data: Quote }>("/pricing/quote?salary_minor=600000");
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const number = (value: number) => formatNumber(value, locale);
  const points = number(pricing.rules.trusted_discount_points);

  return (
    <div className="flex flex-col gap-6 rounded-[28px] border border-line bg-surface p-5 shadow-[0_20px_50px_rgba(11,40,38,0.1)] sm:p-8">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex flex-col gap-1.5">
          <Eyebrow>{t("oneTime")}</Eyebrow>
          <h2 className="text-2xl leading-tight font-extrabold tracking-[-0.02em] sm:text-3xl">
            {t("tutorTitle")}
          </h2>
        </div>
        <p className="text-sm text-muted">{t("due", { days: number(pricing.rules.due_days) })}</p>
      </div>
      <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {pricing.slabs.map((slab, index) => {
          const below = pricing.slabs[index - 1]?.up_to_minor;
          return (
            <li
              key={index}
              className="flex flex-col gap-1.5 rounded-[20px] border border-line p-[22px]"
            >
              <h3 className="text-[13px] font-bold text-muted">
                {slab.up_to_minor === null
                  ? t("above", { amount: money(below ?? 0) })
                  : below
                    ? t("between", { from: money(below + 100), to: money(slab.up_to_minor) })
                    : t("upTo", { amount: money(slab.up_to_minor) })}
              </h3>
              <p className="text-[40px] leading-none font-extrabold tracking-[-0.03em] text-primary">
                {number(slab.rate_percent)}%
              </p>
              <p className="text-[13px]">
                {slab.cap_minor === null
                  ? t("ofFirst")
                  : t("cap", { amount: money(slab.cap_minor) })}
              </p>
            </li>
          );
        })}
        <li className="flex flex-col gap-1.5 rounded-[20px] bg-accent-soft p-[22px] text-accent-ink">
          <h3 className="text-[13px] font-bold">{t("trusted")}</h3>
          <p className="text-[40px] leading-none font-extrabold tracking-[-0.03em]">−{points}</p>
          <p className="text-[13px]">{t("trustedNote")}</p>
        </li>
      </ul>
      {quote && <FeeCalculator first={quote.data} />}
      <ul className="grid gap-3.5 sm:grid-cols-2">
        {(["early", "unpaid", "raise", "trusted"] as const).map((key) => (
          <li key={key} className="rounded-[18px] border border-line p-5">
            <h3 className="text-[15px] font-extrabold">{t(`cases.${key}.title`)}</h3>
            <p className="mt-0.5 text-[13px] leading-normal text-muted">
              {t(`cases.${key}.text`, { points })}
            </p>
          </li>
        ))}
      </ul>
    </div>
  );
}

export async function PricingView({ page }: { page: PageContent }) {
  const locale = await getLocale();
  const [t, pricing, faq, { company }] = await Promise.all([
    getTranslations("pricingPage"),
    getPricing(locale),
    getItems<Faq>("faq", locale),
    getSite(),
  ]);
  if (!pricing) return null;
  const values = {
    days: formatNumber(pricing.rules.replacement_days, locale),
    hours: formatNumber(pricing.matching_hours, locale),
  };
  const plans = (group: "matching" | "academy") =>
    pricing.packages
      .filter((item) => item.group === group && PLANS.includes(item.slug as Plan))
      .map((item) => (
        <PlanCard
          key={item.slug}
          plan={item.slug as Plan}
          name={item.name.split(" · ").at(-1)!}
          price={formatMoney(item.price_minor, item.currency, locale)}
          per={t(group === "matching" ? "once" : "monthly")}
          href={group === "matching" ? "/post-requirement" : "/academy"}
          values={{
            ...values,
            classes: formatNumber(item.classes_per_month ?? 0, locale),
          }}
        />
      ));

  function block({ block: name, title, text }: Section) {
    switch (name) {
      case "promises":
        return (
          <ul className="flex flex-wrap justify-around gap-x-6 gap-y-3 rounded-[22px] bg-brand px-7 py-5 text-sm font-bold text-white">
            {(["advance", "apply", "shown", "refund"] as const).map((key) => (
              <li key={key}>
                <span aria-hidden="true" className="text-brand-amber">
                  ✓
                </span>{" "}
                {t(`promises.${key}`)}
              </li>
            ))}
          </ul>
        );
      case "faq":
        return (
          <div className="grid items-start gap-10 lg:grid-cols-[1fr_2fr]">
            <JsonLd
              data={{
                "@type": "FAQPage",
                mainEntity: faq.map(({ question, answer }) => ({
                  "@type": "Question",
                  name: question,
                  acceptedAnswer: { "@type": "Answer", text: answer },
                })),
              }}
            />
            <div className="flex flex-col gap-4">
              <Eyebrow>{t("faq")}</Eyebrow>
              <SectionTitle className="sm:text-4xl">{title}</SectionTitle>
              <p className="text-[15px] leading-relaxed text-muted">{text}</p>
              <Card className="mt-1 flex flex-col gap-2.5">
                <h3 className="font-extrabold">{t("talk")}</h3>
                <p className="text-sm text-muted">
                  {t("hotline", { hotline: company.hotline })}
                </p>
                <ButtonLink href="/contact" className="self-start">
                  {t("contact")}
                </ButtonLink>
              </Card>
            </div>
            <div className="flex min-w-0 flex-col gap-2.5">
              {faq.map(({ id, question, answer }, index) => (
                <details
                  key={id}
                  open={index === 0}
                  className="group rounded-2xl border border-line bg-surface open:border-primary"
                >
                  <summary className="flex items-center justify-between gap-4 px-5 py-4 font-bold">
                    {question}
                    <span
                      aria-hidden="true"
                      className="flex size-[30px] flex-none items-center justify-center rounded-full bg-surface-2 text-lg group-open:rotate-45"
                    >
                      +
                    </span>
                  </summary>
                  <RichText text={answer} className="px-5 pb-5 text-[15px]" />
                </details>
              ))}
            </div>
          </div>
        );
      case "start":
        return (
          <CallToAction
            title={title ?? ""}
            text={text}
            buttons={[
              { href: "/post-requirement", label: t("post") },
              { href: "/become-a-tutor", label: t("join") },
            ]}
          />
        );
    }
  }

  return (
    <>
      <PricingTabs
        label={t("who")}
        tabs={[
          {
            id: "guardians",
            label: t("tabs.guardians"),
            content: (
              <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <PlanCard
                  plan="self"
                  name={t("selfName")}
                  price={t("free")}
                  per={t("always")}
                  href="/post-requirement"
                  values={values}
                />
                {plans("matching")}
              </ul>
            ),
          },
          { id: "tutors", label: t("tabs.tutors"), content: <TutorFees pricing={pricing} /> },
          {
            id: "families",
            label: t("tabs.families"),
            content: (
              <>
                <ul className="mx-auto grid max-w-[1100px] gap-5 md:grid-cols-3">
                  {plans("academy")}
                </ul>
                <p className="mt-5 text-center text-[13px] text-muted">{t("familyNote")}</p>
              </>
            ),
          },
        ]}
      >
        <h1 className="max-w-[820px] text-4xl leading-[1.12] font-extrabold tracking-[-0.03em] sm:text-[52px]">
          {page.title}
        </h1>
        <RichText text={page.intro} className="max-w-[640px] text-lg text-[#a7bdb8]" />
      </PricingTabs>
      <div className="page-width flex flex-col gap-16 pt-12 pb-20 sm:gap-20 sm:pb-24">
        {page.sections.map((section, index) => (
          <section
            key={section.block ?? index}
            id={section.block === "faq" ? "faq" : undefined}
            className="scroll-mt-6"
          >
            {block(section)}
          </section>
        ))}
      </div>
    </>
  );
}
