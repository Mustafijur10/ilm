import { getLocale, getTranslations } from "next-intl/server";
import { buttonClass, ButtonLink } from "@/components/ui/button";
import { SelectField } from "@/components/ui/field";
import { Icon, type IconName } from "@/components/ui/icon";
import { JsonLd } from "@/components/json-ld";
import { TextLink } from "@/features/auth/parts";
import { Waitlist } from "@/features/matching/waitlist";
import { Link } from "@/i18n/navigation";
import { getCurrentUser } from "@/lib/auth";
import { getAreas, getSubjects } from "@/lib/catalog";
import { cn } from "@/lib/cn";
import {
  getBanners,
  getPricing,
  type BannerForm,
  type PageContent,
  type Section,
} from "@/lib/content";
import { formatMoney, formatNumber } from "@/lib/format";
import { getSite } from "@/lib/site";
import { BannerView } from "./banner";
import { Carousel } from "./carousel";
import { feeRange } from "./facts";
import { CallToAction, Eyebrow, Facts, SectionTitle } from "./parts";
import { bannersFor } from "./site-banners";

const ICONS: IconName[] = ["document", "shield", "chat", "classes", "placements"];

async function SearchCard() {
  const locale = await getLocale();
  const [t, search, cities, options] = await Promise.all([
    getTranslations("home.searchCard"),
    getTranslations("search"),
    getAreas(locale),
    getSubjects(locale),
  ]);
  return (
    <form action="/tutors" className="flex flex-col gap-3.5">
      <div>
        <h3 className="text-xl font-extrabold">{t("title")}</h3>
        <p className="mt-0.5 text-[13px] text-muted">{t("text")}</p>
      </div>
      <div className="grid grid-cols-2 gap-3">
        <SelectField label={search("subject")} name="q">
          <option value="">{t("allSubjects")}</option>
          {options.categories.map(({ id, name, skills }) => (
            <optgroup key={id} label={name}>
              {skills.map((skill) => (
                <option key={skill.id}>{skill.name}</option>
              ))}
            </optgroup>
          ))}
        </SelectField>
        <SelectField label={search("class")} name="class">
          <option value="">{search("anyClass")}</option>
          {options.class_levels.map(({ id, name }) => (
            <option key={id} value={id}>
              {name}
            </option>
          ))}
        </SelectField>
        <SelectField label={search("area")} name="area">
          <option value="">{search("allAreas")}</option>
          {cities.map((city) => (
            <optgroup key={city.id} label={city.name}>
              {city.children.map(({ id, slug, name }) => (
                <option key={id} value={slug}>
                  {name}
                </option>
              ))}
            </optgroup>
          ))}
        </SelectField>
        <SelectField label={search("gender")} name="gender">
          {(["any", "female", "male"] as const).map((gender) => (
            <option key={gender} value={gender === "any" ? "" : gender}>
              {search(`genders.${gender}`)}
            </option>
          ))}
        </SelectField>
      </div>
      <button type="submit" className={buttonClass({ size: "lg" })}>
        {t("submit")}
      </button>
      <p className="text-center text-[13px] text-muted">
        {t("or")} <TextLink href="/post-requirement">{t("post")} →</TextLink>
      </p>
    </form>
  );
}

async function TutorCard() {
  const t = await getTranslations("home.tutorCard");
  return (
    <>
      <h3 className="text-xl font-extrabold">{t("title")}</h3>
      <ol className="flex flex-col gap-3 text-sm">
        {([1, 2, 3] as const).map((step) => (
          <li key={step} className="rounded-xl bg-surface-2 px-4 py-3 font-semibold">
            {t(`steps.${step}`)}
          </li>
        ))}
      </ol>
      <ButtonLink href="/become-a-tutor" size="lg">
        {t("submit")}
      </ButtonLink>
      <p className="text-center text-[13px] text-muted">{t("note")}</p>
    </>
  );
}

const CARDS: Record<BannerForm, (() => Promise<React.ReactNode>) | null> = {
  search: SearchCard,
  tutor: TutorCard,
  trial: null,
};

async function HomeCarousel() {
  const user = await getCurrentUser();
  const [t, banners] = await Promise.all([
    getTranslations("home"),
    getBanners(await getLocale()),
  ]);
  const list = bannersFor(banners?.home ?? [], user);
  if (!banners || !list.length) return null;
  return (
    <Carousel
      settings={banners.carousel}
      slides={list.map((banner) => {
        const Card = banner.form && CARDS[banner.form];
        return {
          id: banner.id,
          name: banner.badge ?? banner.title ?? "",
          content: (
            <BannerView
              size="hero"
              // The card has its own main button.
              banner={Card ? { ...banner, primary_label: null } : banner}
              points={
                banner.form
                  ? ([1, 2, 3] as const).map((n) => t(`points.${banner.form!}.${n}`))
                  : []
              }
              aside={Card && <Card />}
            />
          ),
        };
      })}
    />
  );
}

export async function HomeView({ page }: { page: PageContent }) {
  const locale = await getLocale();
  const [t, pricing, cities, options, { company }] = await Promise.all([
    getTranslations("home"),
    getPricing(locale),
    getAreas(locale),
    getSubjects(locale),
    getSite(),
  ]);
  const number = (value: number) => formatNumber(value, locale);
  const days = number(pricing?.rules.replacement_days ?? 30);
  const fee = feeRange(pricing, locale);
  const areas = cities.flatMap(({ children }) => children);
  const closed = areas.filter((area) => !area.is_live);
  const prices = (pricing?.packages ?? [])
    .filter(({ group }) => group === "academy")
    .map(({ price_minor }) => price_minor);

  function block({ block: name, title, text }: Section) {
    switch (name) {
      case "numbers":
        return (
          <Facts
            items={[
              { value: fee, label: t("numbers.fee") },
              { value: t("numbers.days", { days }), label: t("numbers.daysNote") },
              { value: t("numbers.levels"), label: t("numbers.levelsNote") },
              { value: `৳${number(0)}`, label: t("numbers.advance") },
            ]}
          />
        );
      case "categories":
        return (
          <>
            <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
              <div className="flex flex-col gap-2">
                <Eyebrow>{t("categories")}</Eyebrow>
                <SectionTitle>{title}</SectionTitle>
              </div>
              <TextLink href="/tutors">{t("browse")} →</TextLink>
            </div>
            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
              {options.categories.map(({ id, name: category, skills }, index) => (
                <li key={id}>
                  <Link
                    href="/tutors"
                    className="flex h-full flex-col gap-3 rounded-[20px] border border-line bg-surface p-6 hover:border-primary"
                  >
                    <span className="flex size-12 items-center justify-center rounded-[14px] bg-primary-soft text-primary-ink">
                      <Icon name={ICONS[index % ICONS.length]} size={24} />
                    </span>
                    <span className="text-[19px] font-extrabold">{category}</span>
                    <span className="text-sm leading-normal text-muted">
                      {skills
                        .slice(0, 6)
                        .map((skill) => skill.name)
                        .join(", ")}
                    </span>
                  </Link>
                </li>
              ))}
              <li className="flex flex-col gap-2.5 rounded-[20px] border border-dashed border-line-strong bg-surface-2 p-6">
                <span className="text-[19px] font-extrabold">{t("more.title")}</span>
                <span className="text-sm leading-relaxed text-muted">{t("more.text")}</span>
              </li>
            </ul>
          </>
        );
      case "steps":
        return (
          <>
            <div className="mb-9 flex flex-col items-center gap-2 text-center">
              <Eyebrow>{t("how")}</Eyebrow>
              <SectionTitle>{title}</SectionTitle>
            </div>
            <div className="grid gap-6 lg:grid-cols-2">
              {(["guardians", "tutors"] as const).map((who) => {
                const dark = who === "tutors";
                return (
                  <div
                    key={who}
                    className={cn(
                      "flex flex-col gap-5 rounded-3xl p-6 sm:p-8",
                      dark ? "bg-brand-dark text-white" : "border border-line bg-surface",
                    )}
                  >
                    <h3 className="flex flex-wrap items-center gap-2.5 text-xl font-extrabold">
                      {t(`steps.${who}.title`)}
                      <span
                        className={cn(
                          "rounded-full px-2.5 py-1 text-[13px] font-bold",
                          dark
                            ? "bg-brand-amber text-brand-dark"
                            : "bg-primary-soft text-primary-ink",
                        )}
                      >
                        {t(`steps.${who}.badge`)}
                      </span>
                    </h3>
                    <ol className="flex flex-col gap-5">
                      {([1, 2, 3, 4] as const).map((step) => (
                        <li key={step} className="flex gap-4">
                          <span
                            aria-hidden="true"
                            className={cn(
                              "flex size-[34px] flex-none items-center justify-center rounded-full font-extrabold",
                              dark ? "bg-brand-amber text-brand-dark" : "bg-brand text-white",
                            )}
                          >
                            {number(step)}
                          </span>
                          <div>
                            <h4 className="font-bold">{t(`steps.${who}.${step}.title`)}</h4>
                            <p className={cn("mt-0.5 text-sm", dark ? "text-[#a7bdb8]" : "text-muted")}>
                              {t(`steps.${who}.${step}.text`, {
                                days,
                                due: number(pricing?.rules.due_days ?? 7),
                              })}
                            </p>
                          </div>
                        </li>
                      ))}
                    </ol>
                  </div>
                );
              })}
            </div>
          </>
        );
      case "compare":
        return (
          <div className="grid items-start gap-10 lg:grid-cols-[2fr_3fr]">
            <div className="flex flex-col gap-4">
              <Eyebrow>{t("why")}</Eyebrow>
              <SectionTitle>{title}</SectionTitle>
              <p className="leading-relaxed text-muted">{text}</p>
              <ul className="mt-1 flex flex-col gap-2.5 text-[15px] font-semibold">
                {(["both", "female", "replacement", "fee", "subjects"] as const).map((key) => (
                  <li key={key}>✓ {t(`reasons.${key}`, { days })}</li>
                ))}
              </ul>
            </div>
            <div
              role="region"
              aria-label={title ?? undefined}
              tabIndex={0}
              className="overflow-x-auto rounded-3xl border border-line bg-surface"
            >
              <table className="w-full min-w-[540px] text-left text-sm [&_td]:px-5 [&_td]:py-4 [&_th]:px-5 [&_th]:py-4">
                <thead className="bg-surface-2 text-muted">
                  <tr>
                    <td />
                    <th scope="col">{t("table.facebook")}</th>
                    <th scope="col">{t("table.agencies")}</th>
                    <th scope="col" className="text-primary-ink">
                      ILM
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {(["verification", "fee", "advance", "replacement", "privacy"] as const).map(
                    (row) => (
                      <tr key={row} className="border-t border-line">
                        <th scope="row">{t(`table.${row}.name`)}</th>
                        <td className="text-muted">{t(`table.${row}.facebook`)}</td>
                        <td className="text-muted">{t(`table.${row}.agencies`)}</td>
                        <td className="font-bold">{t(`table.${row}.ilm`, { days, fee })}</td>
                      </tr>
                    ),
                  )}
                </tbody>
              </table>
            </div>
          </div>
        );
      case "areas":
        return (
          <div className="grid items-center gap-8 rounded-3xl border border-line bg-surface p-6 sm:p-10 lg:grid-cols-[3fr_2fr]">
            <div className="flex flex-col gap-4">
              <Eyebrow>{t("areas")}</Eyebrow>
              <SectionTitle className="sm:text-[32px]">{title}</SectionTitle>
              <p className="text-[15px] leading-relaxed text-muted">{text}</p>
              <ul className="flex flex-wrap gap-2 text-[13px]">
                {[...areas.filter(({ is_live }) => is_live), ...closed].map((area) => (
                  <li key={area.id}>
                    <Link
                      href={`/tutors/${area.slug}`}
                      className={cn(
                        "inline-flex min-h-9 items-center rounded-full px-3.5",
                        area.is_live
                          ? "bg-primary font-bold text-on-primary"
                          : "bg-surface-2 font-semibold text-muted",
                      )}
                    >
                      {t(area.is_live ? "live" : "waitlist", { area: area.name })}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
            {closed.length > 0 && <Waitlist areas={closed} />}
          </div>
        );
      case "academy":
        return (
          <div className="grid items-center gap-8 rounded-[28px] bg-brand-dark p-7 text-white sm:p-12 lg:grid-cols-[3fr_2fr]">
            <div className="flex flex-col gap-4">
              <Eyebrow onDark>{t("academy.eyebrow")}</Eyebrow>
              <SectionTitle>{title}</SectionTitle>
              <p className="leading-relaxed text-[#a7bdb8]">
                {text}{" "}
                {prices.length > 0 &&
                  t("academy.price", {
                    price: formatMoney(Math.min(...prices), "BDT", locale),
                  })}
              </p>
              <div className="mt-1 flex flex-wrap gap-3">
                <ButtonLink href="/academy" variant="accent" size="lg">
                  {t("academy.trial")}
                </ButtonLink>
              </div>
            </div>
            <div className="flex flex-col gap-3 rounded-[20px] bg-[#123a37] p-6 text-sm">
              <h3 className="text-[13px] font-bold text-brand-mint">{t("academy.sample")}</h3>
              {([1, 2, 3] as const).map((row) => (
                <p
                  key={row}
                  className="flex justify-between gap-3 rounded-xl bg-brand-dark px-4 py-3.5"
                >
                  <span>{t(`academy.rows.${row}.left`)}</span>
                  <b className="text-right">{t(`academy.rows.${row}.right`)}</b>
                </p>
              ))}
            </div>
          </div>
        );
      case "join":
        return (
          <CallToAction
            title={title ?? ""}
            text={text}
            buttons={[
              { href: "/become-a-tutor", label: t("join") },
              { href: "/pricing#tutors", label: t("fees") },
            ]}
          />
        );
    }
  }

  const hero = page.sections[0]?.block === "carousel";
  const sections = page.sections.map((section, index) => ({ section, index }));
  return (
    <>
      <JsonLd
        data={{
          "@type": "Organization",
          name: company.name,
          url: process.env.SITE_URL,
          logo: `${process.env.SITE_URL}/share.png`,
          ...(/^\+?\d/.test(company.hotline) && { telephone: company.hotline }),
          ...(company.support_email.includes("@") && { email: company.support_email }),
          areaServed: "Dhaka",
        }}
      />
      <h1 className={hero ? "sr-only" : "page-width pt-14 text-4xl font-extrabold"}>
        {page.title}
      </h1>
      {hero && <HomeCarousel />}
      <div className="flex flex-col gap-16 py-10 sm:gap-24 sm:pb-24">
        {sections.map(({ section, index }) =>
          section.block === "carousel" ? (
            index > 0 && <HomeCarousel key="carousel" />
          ) : (
            <section key={section.block ?? index} className="page-width">
              {block(section)}
            </section>
          ),
        )}
      </div>
    </>
  );
}
