import { getLocale, getTranslations } from "next-intl/server";
import { Avatar } from "@/components/avatar";
import { ButtonLink } from "@/components/ui/button";
import { Icon, type IconName } from "@/components/ui/icon";
import { TextLink } from "@/features/auth/parts";
import { cn } from "@/lib/cn";
import {
  getItems,
  getPricing,
  type Member,
  type Milestone,
  type PageContent,
  type Section,
} from "@/lib/content";
import { formatNumber } from "@/lib/format";
import { feeRange } from "./facts";
import { CallToAction, Eyebrow, Facts, SectionTitle } from "./parts";
import { RichText } from "./rich-text";

const VALUES: Record<string, IconName> = {
  safety: "shield",
  fees: "finance",
  knowledge: "document",
  honesty: "approvals",
  modesty: "people",
  follow: "chat",
};

export async function AboutView({ page }: { page: PageContent }) {
  const locale = await getLocale();
  const [t, levels, pricing, team, milestones] = await Promise.all([
    getTranslations("aboutPage"),
    getTranslations("verification.levels"),
    getPricing(locale),
    getItems<Member>("team", locale),
    getItems<Milestone>("milestone", locale),
  ]);
  const number = (value: number) => formatNumber(value, locale);
  const days = number(pricing?.rules.replacement_days ?? 30);
  const fee = feeRange(pricing, locale);

  function block({ block: name, title, text }: Section) {
    switch (name) {
      case "numbers":
        return (
          <Facts
            joined
            items={[
              { value: t("numbers.founded"), label: t("numbers.foundedNote") },
              { value: t("numbers.levels"), label: t("numbers.levelsNote") },
              { value: t("numbers.days", { days }), label: t("numbers.daysNote") },
              { value: `৳${number(0)}`, label: t("numbers.advance") },
            ]}
          />
        );
      case "story":
        return (
          <div className="grid items-start gap-10 lg:grid-cols-2 lg:gap-14">
            <div className="flex flex-col gap-4">
              <Eyebrow>{t("story")}</Eyebrow>
              <SectionTitle>{title}</SectionTitle>
              <RichText text={text} />
            </div>
            <ul className="grid gap-4 sm:grid-cols-2">
              {(["oldFee", "newFee", "oldPeople", "newPeople"] as const).map((key) => {
                const old = key.startsWith("old");
                return (
                  <li
                    key={key}
                    className={cn(
                      "rounded-[20px] p-[22px]",
                      old ? "bg-danger-soft text-danger-ink" : "bg-primary-soft text-primary-ink",
                    )}
                  >
                    <p className="text-[13px] font-extrabold">{t(old ? "oldWay" : "newWay")}</p>
                    <p
                      className={cn(
                        "mt-2 leading-tight font-extrabold",
                        key.endsWith("Fee") ? "text-3xl" : "text-xl",
                      )}
                    >
                      {t(`compare.${key}`, { fee })}
                    </p>
                    {key.endsWith("Fee") && (
                      <p className="mt-1 text-sm">{t(old ? "oldFeeNote" : "newFeeNote")}</p>
                    )}
                  </li>
                );
              })}
            </ul>
          </div>
        );
      case "mission":
        return (
          <ul className="grid gap-5 md:grid-cols-3">
            {(["mission", "vision", "where"] as const).map((key, index) => (
              <li
                key={key}
                className={cn(
                  "flex flex-col gap-3 rounded-3xl p-7",
                  index === 0 ? "bg-brand-dark text-white" : "border border-line bg-surface",
                )}
              >
                <h2
                  className={cn(
                    "text-[13px] font-extrabold tracking-[0.08em] uppercase",
                    index === 0 ? "text-brand-mint" : "text-primary",
                  )}
                >
                  {t(`${key}.title`)}
                </h2>
                <p className="text-xl leading-[1.45] font-bold">{t(`${key}.text`)}</p>
              </li>
            ))}
          </ul>
        );
      case "values":
        return (
          <>
            <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
              <div className="flex flex-col gap-3">
                <Eyebrow>{t("values")}</Eyebrow>
                <SectionTitle>{title}</SectionTitle>
              </div>
              <p className="max-w-[460px] text-[15px] leading-relaxed text-muted">{text}</p>
            </div>
            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
              {Object.entries(VALUES).map(([key, icon]) => (
                <li
                  key={key}
                  className="flex flex-col gap-3.5 rounded-[22px] border border-line bg-surface p-7"
                >
                  <span className="flex size-[52px] items-center justify-center rounded-2xl bg-primary-soft text-primary-ink">
                    <Icon name={icon} size={24} />
                  </span>
                  <h3 className="text-[19px] font-extrabold">
                    {t(`value.${key as "safety"}.title`)}
                  </h3>
                  <p className="text-sm leading-relaxed text-muted">
                    {t(`value.${key as "safety"}.text`, { days })}
                  </p>
                </li>
              ))}
            </ul>
          </>
        );
      case "levels":
        return (
          <div className="flex flex-col gap-8 rounded-[28px] bg-brand-dark p-7 text-white sm:p-11">
            <div className="flex flex-wrap items-end justify-between gap-4">
              <div className="flex flex-col gap-3">
                <Eyebrow onDark>{t("levels")}</Eyebrow>
                <SectionTitle className="sm:text-[34px]">{title}</SectionTitle>
              </div>
              <TextLink href="/become-a-tutor#levels" className="text-brand-mint!">
                {t("levelsMore")} →
              </TextLink>
            </div>
            <ol className="grid gap-6 sm:grid-cols-2 lg:grid-cols-5">
              {([1, 2, 3, 4, 5] as const).map((level) => (
                <li key={level} className="flex flex-col gap-2.5">
                  <span
                    aria-hidden="true"
                    className={cn(
                      "flex size-11 items-center justify-center rounded-full font-extrabold ring-6 ring-[#123a37]",
                      level === 5 ? "bg-brand-amber text-brand-dark" : "bg-brand",
                    )}
                  >
                    {number(level)}
                  </span>
                  <h3 className="mt-1 font-extrabold">{levels(`${level}.name`)}</h3>
                  <p className="text-[13px] leading-normal text-[#a7bdb8]">
                    {levels(`${level}.text`)}
                  </p>
                </li>
              ))}
            </ol>
          </div>
        );
      case "journey":
        return milestones.length === 0 ? null : (
          <>
            <div className="mb-8 flex flex-col gap-3">
              <Eyebrow>{t("journey")}</Eyebrow>
              <SectionTitle>{title}</SectionTitle>
            </div>
            <ol className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
              {milestones.map((item) => {
                const done = item.group === "done";
                return (
                  <li key={item.id} className="flex flex-col gap-2.5">
                    <span aria-hidden="true" className="flex items-center gap-2.5">
                      <span
                        className={cn(
                          "size-4 rounded-full border-[3px]",
                          done ? "border-primary bg-primary" : "border-line-strong bg-surface",
                        )}
                      />
                      <span className={cn("h-0.5 flex-1", done ? "bg-primary" : "bg-line-strong")} />
                    </span>
                    <p
                      className={cn(
                        "text-[13px] font-extrabold",
                        done ? "text-primary-ink" : "text-muted",
                      )}
                    >
                      {item.date}
                    </p>
                    <h3 className="text-lg font-extrabold">{item.title}</h3>
                    <p className="text-sm leading-normal text-muted">{item.text}</p>
                  </li>
                );
              })}
            </ol>
          </>
        );
      case "team":
        return team.length === 0 ? null : (
          <>
            <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
              <div className="flex flex-col gap-3">
                <Eyebrow>{t("team")}</Eyebrow>
                <SectionTitle>{title}</SectionTitle>
              </div>
              <TextLink href="/contact">{t("workWithUs")} →</TextLink>
            </div>
            <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
              {team.map((member) => (
                <li
                  key={member.id}
                  className="overflow-hidden rounded-[22px] border border-line bg-surface"
                >
                  <div className="flex h-[200px] items-center justify-center bg-linear-160 from-primary-soft to-surface">
                    <Avatar
                      name={member.name}
                      photo={member.image_url}
                      className="size-28 bg-surface text-[28px] shadow-lg"
                    />
                  </div>
                  <div className="p-5">
                    <h3 className="text-[17px] font-extrabold">{member.name}</h3>
                    <p className="mt-1 text-sm text-muted">{member.role}</p>
                  </div>
                </li>
              ))}
            </ul>
          </>
        );
      case "partner":
        return (
          <CallToAction
            tone="brand"
            title={title ?? ""}
            text={text}
            buttons={[
              { href: "/contact", label: t("contact") },
              { href: "/pricing", label: t("pricing") },
            ]}
          />
        );
    }
  }

  return (
    <>
      <section className="bg-brand-dark bg-[radial-gradient(circle_at_88%_15%,#145a53_0,transparent_42%),radial-gradient(circle_at_5%_95%,#123a37_0,transparent_40%)] text-white">
        <div className="page-width grid items-center gap-12 py-14 sm:py-[88px] lg:grid-cols-[1.4fr_1fr]">
          <div className="flex flex-col gap-5">
            <Eyebrow onDark>{t("eyebrow")}</Eyebrow>
            <h1 className="text-4xl leading-[1.12] font-extrabold tracking-[-0.03em] sm:text-[52px]">
              {page.title}
            </h1>
            <RichText text={page.intro} className="max-w-[640px] text-lg text-[#c9dad6]" />
            <div className="flex flex-wrap gap-3">
              <ButtonLink href="/tutors" variant="accent" size="lg">
                {t("findTutor")}
              </ButtonLink>
              <ButtonLink
                href="/become-a-tutor"
                size="lg"
                variant="glass"
              >
                {t("join")}
              </ButtonLink>
            </div>
          </div>
          <div className="flex min-h-56 flex-col justify-between gap-6 rounded-3xl bg-brand-amber p-7 text-brand-dark">
            <p className="text-[13px] font-extrabold">{t("promise")}</p>
            <p className="text-3xl leading-tight font-extrabold">{t("promiseText")}</p>
          </div>
        </div>
      </section>
      <div className="page-width flex flex-col gap-16 py-14 sm:gap-24 sm:pb-24">
        {page.sections.map((section, index) => {
          const content = block(section);
          return content ? <section key={section.block ?? index}>{content}</section> : null;
        })}
      </div>
    </>
  );
}
