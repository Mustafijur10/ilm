import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Badge } from "@/components/ui/display";
import { HashScroll } from "@/features/content/hash-scroll";
import { Eyebrow, SectionTitle } from "@/features/content/parts";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { TimeConverter } from "./converter";
import { countriesOf } from "./countries";
import { TrialForm } from "./trial-form";
import { CURRENCIES, type Course, type Plan, type Zones } from "./types";

const TONES = { quran: "primary", language: "warning", school: "info" } as const;
/** The places of the design's converter. */
const PLACES = ["AE", "SA", "GB", "US", "MY"];
const now = () => new Date().toISOString();

export async function AcademyPage() {
  const [t, locale, user, answer] = await Promise.all([
    getTranslations("academy"),
    getLocale(),
    getCurrentUser(),
    apiAsVisitor<{ data: { courses: Course[]; plans: Plan[]; zones: Zones } }>("/academy"),
  ]);
  if (!answer) return null;
  const { courses, plans, zones } = answer.data;
  const countries = countriesOf(zones, locale);
  const number = (value: number) => formatNumber(value, locale);
  return (
    <>
      <HashScroll />
      <section className="bg-brand-dark text-white">
        <div className="page-width grid items-center gap-10 py-14 lg:grid-cols-[3fr_2fr] lg:py-20">
          <div className="flex min-w-0 flex-col items-start gap-5">
            <Eyebrow onDark>{t("eyebrow")}</Eyebrow>
            <h1 className="text-[34px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[48px]">{t("title")}</h1>
            <p className="max-w-xl text-lg leading-relaxed text-[#c8dad6]">{t("text")}</p>
            <div className="flex flex-wrap gap-3">
              <ButtonLink href="/academy#trial" size="lg" variant="accent">
                {t("trial")}
              </ButtonLink>
              <ButtonLink href="/academy#plans" size="lg" variant="glass">
                {t("seePlans")}
              </ButtonLink>
            </div>
          </div>
          <TimeConverter
            today={now()}
            places={countries.flatMap((country) =>
              PLACES.includes(country.code) ? [{ ...country, zone: zones[country.code][0] }] : [],
            )}
          />
        </div>
      </section>

      <section className="page-width flex flex-col gap-7 py-14 lg:py-20">
        <SectionTitle>{t("courses")}</SectionTitle>
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {courses.map((course) => (
            <li key={course.id} className="flex flex-col items-start gap-2.5 rounded-[22px] border border-line bg-surface p-6">
              <Badge tone={TONES[course.topic]}>{t(`topics.${course.topic}`)}</Badge>
              <h3 className="text-lg font-extrabold">{course.title}</h3>
              <p className="leading-relaxed text-muted">{course.body}</p>
              <p className="mt-auto text-sm font-bold">{course.ages}</p>
            </li>
          ))}
        </ul>
      </section>

      <section id="plans" className="scroll-mt-24 bg-surface-2">
        <div className="page-width flex flex-col gap-7 py-14 lg:py-20">
          <div className="flex max-w-2xl flex-col gap-3">
            <SectionTitle>{t("plans")}</SectionTitle>
            <p className="leading-relaxed text-muted">{t("plansText")}</p>
          </div>
          <ul className="grid items-stretch gap-4 lg:grid-cols-3">
            {plans.map((plan) => (
              <li
                key={plan.id}
                className={cn(
                  "flex flex-col gap-4 rounded-3xl border bg-surface p-7",
                  plan.is_popular ? "border-2 border-primary" : "border-line",
                )}
              >
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <h3 className="text-lg font-extrabold">{plan.name}</h3>
                  {plan.is_popular && <Badge tone="warning">{t("popular")}</Badge>}
                </div>
                <p>
                  <b className="text-[40px] leading-none font-extrabold">{formatMoney(plan.prices.USD, "USD", locale)}</b>{" "}
                  <span className="text-muted">{t("perMonth")}</span>
                  <span className="mt-2 block text-sm text-muted">
                    {CURRENCIES.slice(1)
                      .map((currency) => formatMoney(plan.prices[currency], currency, locale))
                      .join(" · ")}
                  </span>
                </p>
                <ul className="flex flex-col gap-2 text-sm">
                  {[t("classes", { count: number(plan.classes), minutes: number(plan.minutes) }), ...plan.features].map((line) => (
                    <li key={line}>✓ {line}</li>
                  ))}
                </ul>
                <ButtonLink
                  href="/academy#trial"
                  variant={plan.is_popular ? "primary" : "outline"}
                  className="mt-auto"
                  aria-label={`${t("start")}: ${plan.name}`}
                >
                  {t("start")}
                </ButtonLink>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section id="trial" className="page-width grid scroll-mt-24 items-start gap-10 py-14 lg:grid-cols-[2fr_3fr] lg:py-20">
        <div className="flex min-w-0 flex-col gap-4">
          <SectionTitle>{t("book")}</SectionTitle>
          <p className="leading-relaxed text-muted">{t("bookText")}</p>
          <ul className="flex flex-col gap-2.5 font-semibold">
            {(["1", "2", "3"] as const).map((point) => (
              <li key={point}>✓ {t(`points.${point}`)}</li>
            ))}
          </ul>
        </div>
        <TrialForm countries={countries} zones={zones} courses={courses} known={user?.role === "family" ? user.name : ""} />
      </section>
    </>
  );
}
