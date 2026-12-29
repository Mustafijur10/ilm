import { getLocale, getTranslations } from "next-intl/server";
import { Button, ButtonLink } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import { Pager } from "@/components/ui/pager";
import { Eyebrow, SectionTitle } from "@/features/content/parts";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { getSubjects } from "@/lib/catalog";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { ClassCard } from "./parts";
import type { ClassRules, Classroom } from "./types";

type Answer = {
  data: Classroom[];
  meta: { current_page: number; last_page: number; total: number };
  categories: { slug: string; name: string }[];
  rules: ClassRules;
};
type Search = Promise<Record<string, string | string[] | undefined>>;

const AUDIENCES = ["mixed", "girls", "boys"] as const;
const SORTS = ["popular", "soon", "price"] as const;

function Pill({ href, active, children }: { href: string; active: boolean; children: string }) {
  return (
    <Link
      href={href}
      aria-current={active ? "true" : undefined}
      scroll={false}
      className={cn(
        "inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-bold",
        active ? "border-primary bg-primary text-on-primary" : "border-line-strong bg-surface",
      )}
    >
      {children}
    </Link>
  );
}

export async function BrowseClasses({ searchParams }: { searchParams: Search }) {
  const raw = await searchParams;
  const pick = (name: string, test: RegExp) => (test.test(String(raw[name] ?? "")) ? String(raw[name]) : "");
  const chosen = {
    category: pick("category", /^[a-z0-9-]{1,80}$/),
    level: pick("level", /^\d{1,6}$/),
    audience: pick("audience", /^(mixed|girls|boys)$/),
    sort: pick("sort", /^(popular|soon|price)$/),
  };
  const query = (change: Partial<typeof chosen> & { page?: string } = {}) => {
    const all = Object.entries({ ...chosen, ...change }).filter(([, value]) => value);
    return new URLSearchParams(all as [string, string][]).toString();
  };
  const link = (change: Parameters<typeof query>[0]) => {
    const text = query(change);
    return `/classes${text ? `?${text}` : ""}#list`;
  };
  const locale = await getLocale();
  const [t, answer, { class_levels }] = await Promise.all([
    getTranslations("classes"),
    apiAsVisitor<Answer>(`/classrooms?${query({ page: pick("page", /^[1-9]\d{0,3}$/) })}`),
    getSubjects(locale),
  ]);
  if (!answer) return null;
  const { rules, meta } = answer;
  const number = (value: number) => formatNumber(value, locale);

  return (
    <>
      <section className="bg-brand-dark text-white">
        <div className="page-width grid items-center gap-10 py-14 lg:grid-cols-[3fr_2fr] lg:py-20">
          <div className="flex min-w-0 flex-col items-start gap-5">
            <Eyebrow onDark>{t("hero.eyebrow")}</Eyebrow>
            <h1 className="text-[36px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[52px]">
              {t("hero.title")}
            </h1>
            <p className="max-w-xl text-lg leading-relaxed text-[#c8dad6]">{t("hero.text")}</p>
            <div className="flex flex-wrap gap-3">
              <ButtonLink href="#list" size="lg" variant="accent">
                {t("hero.see")}
              </ButtonLink>
              <ButtonLink href="/teach/open-classroom" size="lg" variant="glass">
                {t("hero.open")}
              </ButtonLink>
            </div>
          </div>
          <div className="flex flex-col gap-4 rounded-[24px] bg-[#123a37] p-6 sm:p-8">
            <h2 className="font-extrabold">{t("hero.split")}</h2>
            <div aria-hidden="true" className="flex h-3 gap-0.5 overflow-hidden rounded-full">
              <span className="bg-brand-amber" style={{ width: `${rules.teacher_percent}%` }} />
              <span className="flex-1 bg-brand-mint" />
            </div>
            <p>
              <b className="text-[34px] font-extrabold text-brand-amber">
                {number(rules.teacher_percent)}%
              </b>{" "}
              {t("hero.teacher")}
            </p>
            <p className="text-sm text-[#c8dad6]">
              <b className="text-brand-mint">{number(100 - rules.teacher_percent)}%</b> {t("hero.ilm")}
            </p>
          </div>
        </div>
      </section>

      <section id="list" className="page-width flex scroll-mt-24 flex-col gap-5 py-12">
        <nav aria-label={t("category")} className="flex flex-wrap gap-2">
          <Pill href={link({ category: "" })} active={!chosen.category}>
            {t("all")}
          </Pill>
          {answer.categories.map(({ slug, name }) => (
            <Pill key={slug} href={link({ category: slug })} active={chosen.category === slug}>
              {name}
            </Pill>
          ))}
        </nav>
        <div className="flex flex-wrap items-end justify-between gap-4">
          <nav aria-label={t("who")} className="flex flex-wrap gap-2">
            <Pill href={link({ audience: "" })} active={!chosen.audience}>
              {t("all")}
            </Pill>
            {AUDIENCES.map((audience) => (
              <Pill key={audience} href={link({ audience })} active={chosen.audience === audience}>
                {t(`audience.${audience}`)}
              </Pill>
            ))}
          </nav>
          <form action="/classes#list" className="flex flex-wrap items-end gap-2.5" key={query()}>
            {chosen.category && <input type="hidden" name="category" value={chosen.category} />}
            {chosen.audience && <input type="hidden" name="audience" value={chosen.audience} />}
            <SelectField label={t("level")} name="level" defaultValue={chosen.level}>
              <option value="">{t("anyLevel")}</option>
              {class_levels.map(({ id, name }) => (
                <option key={id} value={id}>
                  {name}
                </option>
              ))}
            </SelectField>
            <SelectField label={t("sort")} name="sort" defaultValue={chosen.sort || "popular"}>
              {SORTS.map((sort) => (
                <option key={sort} value={sort}>
                  {t(`sorts.${sort}`)}
                </option>
              ))}
            </SelectField>
            <Button type="submit" variant="outline" className="min-h-12">
              {t("show")}
            </Button>
          </form>
        </div>
        <h2 className="text-lg font-extrabold">{t("count", { count: meta.total })}</h2>
        {answer.data.length ? (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {answer.data.map((classroom) => (
              <ClassCard key={classroom.id} classroom={classroom} />
            ))}
          </div>
        ) : (
          <EmptyState
            title={t("empty")}
            text={t("emptyText")}
            action={
              query() ? (
                <ButtonLink href="/classes" variant="outline">
                  {t("clear")}
                </ButtonLink>
              ) : undefined
            }
          />
        )}
        <Pager
          current={meta.current_page}
          last={meta.last_page}
          href={(page) => link({ page: String(page) })}
          labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
        />
      </section>

      <section className="page-width grid gap-5 pb-12 lg:grid-cols-2">
        {(["stepsStudent", "stepsTeacher"] as const).map((side) => {
          const dark = side === "stepsTeacher";
          return (
            <div
              key={side}
              className={cn(
                "flex flex-col gap-5 rounded-[24px] p-6 sm:p-8",
                dark ? "bg-brand-dark text-white" : "border border-line bg-surface",
              )}
            >
              <SectionTitle className="text-xl! sm:text-2xl!">
                {t(dark ? "howTeachers" : "howStudents")}
              </SectionTitle>
              <ol className="flex flex-col gap-4">
                {(["1", "2", "3", "4"] as const).map((step) => (
                  <li key={step} className="flex items-center gap-3.5 font-bold">
                    <span
                      aria-hidden="true"
                      className={cn(
                        "flex size-9 flex-none items-center justify-center rounded-full text-sm font-extrabold",
                        dark ? "bg-brand-amber text-brand-dark" : "bg-brand text-white",
                      )}
                    >
                      {number(Number(step))}
                    </span>
                    {t(`${side}.${step}`, { percent: number(rules.teacher_percent) })}
                  </li>
                ))}
              </ol>
            </div>
          );
        })}
      </section>

      <section className="page-width pb-20">
        <ul className="flex flex-wrap justify-around gap-x-8 gap-y-3 rounded-[20px] bg-brand px-6 py-5 text-sm font-bold text-white">
          {(["refund", "verified", "girls", "noPhone"] as const).map((key) => (
            <li key={key}>
              <span aria-hidden="true" className="text-brand-amber">
                ✓{" "}
              </span>
              {t(`promises.${key}`, { days: number(rules.refund_days) })}
            </li>
          ))}
        </ul>
      </section>
    </>
  );
}
