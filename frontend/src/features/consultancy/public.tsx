import { getLocale, getTranslations } from "next-intl/server";
import { Button, ButtonLink } from "@/components/ui/button";
import { Avatar } from "@/components/avatar";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import { Pager } from "@/components/ui/pager";
import { Notice } from "@/features/auth/parts";
import { When } from "@/features/classes/parts";
import { HashScroll } from "@/features/content/hash-scroll";
import { Eyebrow, SectionTitle } from "@/features/content/parts";
import { Stars } from "@/features/placements/parts";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { BookingPanel } from "./booking-panel";
import { LANGUAGES, type Category, type Expert, type ExpertCard } from "./types";

type Raw = Record<string, string | string[] | undefined>;
type Overview = { data: Category[]; rules: { cancel_hours: number; hold_minutes: number } };
type Experts = { data: ExpertCard[]; meta: { current_page: number; last_page: number } };

const SLUG = /^[a-z0-9-]{1,80}$/;

export async function ConsultancyPage({ searchParams }: { searchParams: Promise<Raw> }) {
  const raw = await searchParams;
  const pick = (name: string, test: RegExp) => (test.test(String(raw[name] ?? "")) ? String(raw[name]) : "");
  const [t, locale, user, overview] = await Promise.all([
    getTranslations("consult"),
    getLocale(),
    getCurrentUser(),
    apiAsVisitor<Overview>("/consultancy"),
  ]);
  if (!overview) return null;
  const { data: categories, rules } = overview;
  const wanted = pick("category", SLUG);
  const current = categories.find(({ slug }) => slug === wanted) ?? categories.find((item) => item.is_featured && item.experts) ?? categories[0];
  const chosen = {
    category: current?.slug ?? "",
    gender: pick("gender", /^(female|male)$/),
    language: pick("language", /^(bn|en)$/),
    page: pick("page", /^[1-9]\d{0,3}$/),
  };
  const query = (change: Partial<typeof chosen> & { expert?: string } = {}) =>
    new URLSearchParams(
      Object.entries({ ...chosen, ...change }).filter((entry): entry is [string, string] => !!entry[1]),
    ).toString();
  const experts = await apiAsVisitor<Experts>(`/consultants?${query()}`);
  const list = experts?.data ?? [];
  const slug = pick("expert", SLUG) || list[0]?.slug;
  const expert = slug ? ((await apiAsVisitor<{ data: Expert }>(`/consultants/${slug}`))?.data ?? null) : null;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const featured = categories.filter((item) => item.is_featured);
  const more = categories.filter((item) => !item.is_featured);
  const learner = !user || (!user.staff && user.role !== "consultant");

  return (
    <>
      <HashScroll />
      <section className="bg-brand-dark text-white">
        <div className="page-width flex flex-col items-start gap-5 py-14 lg:py-20">
          <Eyebrow onDark>{t("hero.eyebrow")}</Eyebrow>
          <h1 className="max-w-3xl text-[36px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[52px]">
            {t.rich("hero.title", { mark: (text) => <span className="text-brand-amber">{text}</span> })}
          </h1>
          <p className="max-w-2xl text-lg leading-relaxed text-[#c8dad6]">{t("hero.text")}</p>
        </div>
      </section>

      <section className="page-width flex flex-col gap-6 py-12" aria-label={t("areas")}>
        <ul className="grid gap-4 lg:grid-cols-3">
          {featured.map((item) => (
            <li key={item.id}>
              <Link
                href={`/consultancy?category=${item.slug}#experts`}
                aria-current={item.id === current?.id ? "true" : undefined}
                className={cn(
                  "flex h-full flex-col gap-2.5 rounded-[22px] border-2 bg-surface p-6 hover:border-primary",
                  item.id === current?.id ? "border-primary" : "border-line",
                )}
              >
                <h2 className="text-xl font-extrabold">{item.name}</h2>
                <p className="leading-relaxed text-muted">{item.body}</p>
                <p className="mt-auto pt-2 text-sm font-extrabold text-primary-ink">
                  {item.from_minor === null ? t("soon") : t("from", { price: money(item.from_minor) })}
                </p>
              </Link>
            </li>
          ))}
        </ul>
        {more.length > 0 && (
          <nav aria-label={t("more")} className="flex flex-wrap items-center gap-2">
            <span className="mr-1 text-sm font-bold">{t("more")}</span>
            {more.map((item) => (
              <Link
                key={item.id}
                href={`/consultancy?category=${item.slug}#experts`}
                aria-current={item.id === current?.id ? "true" : undefined}
                className={cn(
                  "inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-bold",
                  item.id === current?.id ? "border-primary bg-primary text-on-primary" : "border-line-strong bg-surface",
                )}
              >
                {item.name}
              </Link>
            ))}
          </nav>
        )}
      </section>

      <section id="experts" className="scroll-mt-24 bg-surface-2">
        <div className="page-width grid items-start gap-7 py-14 lg:grid-cols-[minmax(0,1fr)_420px]">
          <div className="flex min-w-0 flex-col gap-5">
            <SectionTitle>{current ? t("experts", { category: current.name }) : t("areas")}</SectionTitle>
            <form action="/consultancy#experts" key={query()} className="flex flex-wrap items-end gap-2.5">
              <input type="hidden" name="category" value={chosen.category} />
              <SelectField label={t("gender")} name="gender" defaultValue={chosen.gender}>
                <option value="">{t("anyGender")}</option>
                <option value="female">{t("female")}</option>
                <option value="male">{t("male")}</option>
              </SelectField>
              <SelectField label={t("language")} name="language" defaultValue={chosen.language}>
                <option value="">{t("anyLanguage")}</option>
                {LANGUAGES.map((item) => (
                  <option key={item} value={item}>
                    {t(`languages.${item}`)}
                  </option>
                ))}
              </SelectField>
              <Button type="submit" variant="outline" className="min-h-12">
                {t("show")}
              </Button>
            </form>
            {list.length ? (
              <ul className="flex flex-col gap-4">
                {list.map((item) => (
                  <li key={item.id}>
                    <article
                      className={cn(
                        "flex flex-col gap-4 rounded-[22px] border-2 bg-surface p-5 sm:flex-row",
                        item.slug === expert?.slug ? "border-primary" : "border-line",
                      )}
                    >
                      <Avatar name={item.name} photo={null} className="size-14" />
                      <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                          <h3 className="text-lg font-extrabold">{item.name}</h3>
                          <Badge tone="success">{t(`proofs.${item.proof}`)}</Badge>
                        </div>
                        <p className="text-sm font-semibold">{item.title}</p>
                        <p className="text-sm leading-relaxed text-muted">{item.focus}</p>
                        <p className="flex flex-wrap items-center gap-x-2 text-[13px] text-muted">
                          {item.rating !== null && <Stars rating={item.rating} count={item.review_count} />}
                          <span>{t("sessions", { count: item.sessions })}</span>
                          <span>· {item.languages.map((language) => t(`languages.${language}`)).join(", ")}</span>
                        </p>
                        <p className="text-[13px] font-bold text-success-ink">
                          {item.next_free ? (
                            <>
                              {t("nextFree")} <When value={item.next_free} />
                            </>
                          ) : (
                            t("nothingFree")
                          )}
                        </p>
                      </div>
                      <div className="flex flex-wrap items-center justify-between gap-3 sm:flex-col sm:items-end">
                        <p>
                          <b className="text-xl font-extrabold">{money(item.fee_minor)}</b>{" "}
                          <span className="text-[13px] text-muted">/ {t("minutes", { count: item.minutes })}</span>
                        </p>
                        <ButtonLink
                          href={`/consultancy?${query({ expert: item.slug })}#book`}
                          variant={item.slug === expert?.slug ? "primary" : "outline"}
                          aria-label={t("bookOf", { name: item.name })}
                        >
                          {t("book")}
                        </ButtonLink>
                      </div>
                    </article>
                  </li>
                ))}
              </ul>
            ) : (
              <EmptyState title={t("empty")} text={t("emptyText")} />
            )}
            {experts && (
              <Pager
                current={experts.meta.current_page}
                last={experts.meta.last_page}
                href={(page) => `/consultancy?${query({ page: String(page) })}#experts`}
                labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
              />
            )}
            <aside className="rounded-[22px] bg-danger-soft p-5 text-danger-ink">
              <h2 className="font-extrabold">{t("crisis")}</h2>
              <p className="mt-1.5 text-sm leading-relaxed">
                {t.rich("crisisText", {
                  call: (text) => (
                    <a href="tel:999" className="font-extrabold underline">
                      {text}
                    </a>
                  ),
                })}
              </p>
            </aside>
          </div>

          {expert && (
            <Card id="book" className="flex scroll-mt-24 flex-col gap-5 p-6" aria-label={t("panel.title")}>
              <h2 className="text-xl font-extrabold">{t("panel.title")}</h2>
              <div className="flex items-center gap-3 border-b border-line pb-4">
                <Avatar name={expert.name} photo={null} className="size-12 text-sm" />
                <div className="min-w-0">
                  <p className="font-extrabold">{expert.name}</p>
                  <p className="text-[13px] text-muted">{expert.title}</p>
                </div>
              </div>
              <p className="text-sm leading-relaxed whitespace-pre-line">{expert.about}</p>
              {learner ? (
                <BookingPanel
                  key={expert.slug}
                  expert={expert}
                  account={user?.name ?? null}
                  cancelHours={rules.cancel_hours}
                />
              ) : (
                <Notice tone="info">{t("panel.other")}</Notice>
              )}
            </Card>
          )}
        </div>
      </section>

      <section className="page-width flex flex-col gap-7 py-14 lg:py-20">
        <SectionTitle>{t("how")}</SectionTitle>
        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          {(["1", "2", "3", "4", "5"] as const).map((step) => (
            <li key={step} className="flex flex-col gap-2 rounded-[18px] border border-line bg-surface p-5">
              <span
                aria-hidden="true"
                className="flex size-9 items-center justify-center rounded-full bg-primary-soft font-extrabold text-primary-ink"
              >
                {formatNumber(Number(step), locale)}
              </span>
              <h3 className="font-extrabold">{t(`steps.${step}.title`)}</h3>
              <p className="text-sm leading-relaxed text-muted">{t(`steps.${step}.text`)}</p>
            </li>
          ))}
        </ol>
        <ul className="grid gap-4 sm:grid-cols-2">
          {(["private", "verified", "gender", "fees"] as const).map((key) => (
            <li key={key} className="rounded-[18px] bg-primary-soft p-5 text-primary-ink">
              <h3 className="font-extrabold">{t(`promises.${key}.title`)}</h3>
              <p className="mt-1.5 text-sm leading-relaxed">{t(`promises.${key}.text`)}</p>
            </li>
          ))}
        </ul>
        <p className="text-sm text-muted">
          {t("expertAsk")}{" "}
          <Link href="/register?as=consultant" className="font-extrabold text-primary hover:underline">
            {t("expertJoin")}
          </Link>
        </p>
      </section>
    </>
  );
}
