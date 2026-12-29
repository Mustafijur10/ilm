import { notFound, redirect } from "next/navigation";
import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/display";
import { Checkbox, Chip, SelectField, TextField } from "@/components/ui/field";
import { Pager } from "@/components/ui/pager";
import { Notice } from "@/features/auth/parts";
import { Waitlist } from "@/features/matching/waitlist";
import { dateOn, WEEK } from "@/features/tutors/week";
import { apiAsVisitor } from "@/lib/auth";
import { getAreas, getSubjects } from "@/lib/catalog";
import { formatNumber } from "@/lib/format";
import { apiQuery, cleanQuery, searchHref, type RawParams } from "./query";
import { SearchForm } from "./search-form";
import { TutorCard, type TutorSummary } from "./tutor-card";

type Answer = {
  data: TutorSummary[];
  meta: { current_page: number; last_page: number; total: number };
  area: {
    slug: string;
    kind: "city" | "area" | "sub_area";
    is_live: boolean;
    name: string;
  } | null;
  parts: { slug: string; name: string; tutors: number }[];
};

const LEGEND = "mb-2.5 text-[13px] font-extrabold text-muted";

export async function TutorSearch({
  params,
  searchParams,
}: {
  params?: Promise<{ area: string }>;
  searchParams: Promise<RawParams>;
}) {
  const [slug, raw] = [(await params)?.area, await searchParams];
  const query = cleanQuery(raw);
  // Without JavaScript the form sends the area as a filter; it has its own address.
  if (raw.area !== undefined) {
    const area = String(raw.area);
    redirect(searchHref(/^[a-z0-9-]+$/.test(area) ? area : undefined, query));
  }

  const locale = await getLocale();
  const [t, levels, format, answer, cities, options] = await Promise.all([
    getTranslations("search"),
    getTranslations("verification.levels"),
    getFormatter(),
    apiAsVisitor<Answer>(
      `${slug ? `/areas/${encodeURIComponent(slug)}` : ""}/tutors?${apiQuery(query)}`,
    ),
    getAreas(locale),
    getSubjects(locale),
  ]);
  if (!answer) notFound();

  const { data: tutors, meta, area, parts } = answer;
  const number = (value: number) => formatNumber(value, locale);
  const has = (name: string, value: string) => query.getAll(name).includes(value);
  const className = options.class_levels.find(({ id }) => has("class", String(id)))?.name;
  const wishes = [query.get("q"), className, area?.name].filter(Boolean).join(" · ");
  const current = new URLSearchParams(query);
  if (slug) current.set("area", slug);
  const flat = cities.flatMap((city) =>
    city.children.flatMap((place) => [place, ...place.children]),
  );
  const place = flat.find((item) => item.slug === slug);
  const listed = cities.some((city) =>
    [city, ...city.children].some((place) => place.slug === slug),
  );

  return (
    <SearchForm
      current={current.toString()}
      title={
        <h1 className="text-3xl leading-tight font-extrabold tracking-[-0.02em] sm:text-4xl">
          {area ? t("titleIn", { area: area.name }) : t("title")}
        </h1>
      }
      main={
        <>
          <TextField
            label={t("subject")}
            name="q"
            type="search"
            maxLength={60}
            list="skills"
            placeholder={t("subjectExample")}
            defaultValue={query.get("q") ?? ""}
          />
          <datalist id="skills">
            {options.categories.flatMap(({ skills }) =>
              skills.map(({ id, name }) => <option key={id} value={name} />),
            )}
          </datalist>
          <SelectField label={t("area")} name="area" defaultValue={slug ?? ""}>
            <option value="">{t("allAreas")}</option>
            {area && !listed && <option value={area.slug}>{area.name}</option>}
            {cities.map((city) => (
              <optgroup key={city.id} label={city.name}>
                <option value={city.slug}>{t("wholeCity", { city: city.name })}</option>
                {city.children.map((place) => (
                  <option key={place.id} value={place.slug}>
                    {place.name}
                  </option>
                ))}
              </optgroup>
            ))}
          </SelectField>
          <SelectField label={t("class")} name="class" defaultValue={query.get("class") ?? ""}>
            <option value="">{t("anyClass")}</option>
            {options.class_levels.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
        </>
      }
      filters={
        <>
          {parts.length > 0 && (
            <fieldset>
              <legend className={LEGEND}>{t("parts")}</legend>
              {parts.map((part) => (
                <div key={part.slug} className="flex items-center justify-between gap-2">
                  <Checkbox
                    label={part.name}
                    name="part"
                    value={part.slug}
                    defaultChecked={has("part", part.slug)}
                  />
                  <span className="text-sm text-muted">{number(part.tutors)}</span>
                </div>
              ))}
            </fieldset>
          )}
          <fieldset>
            <legend className={LEGEND}>{t("mode")}</legend>
            {(["", "home", "online"] as const).map((mode) => (
              <Checkbox
                key={mode}
                type="radio"
                label={t(`modes.${mode || "either"}`)}
                name="mode"
                value={mode}
                defaultChecked={(query.get("mode") ?? "") === mode}
              />
            ))}
          </fieldset>
          <fieldset>
            <legend className={LEGEND}>{t("curriculum")}</legend>
            {options.curricula.map(({ id, name }) => (
              <Checkbox
                key={id}
                label={name}
                name="curriculum"
                value={id}
                defaultChecked={has("curriculum", String(id))}
              />
            ))}
          </fieldset>
          <fieldset>
            <legend className={LEGEND}>{t("gender")}</legend>
            <div className="flex flex-wrap gap-1.5">
              {(["", "female", "male"] as const).map((gender) => (
                <Chip
                  key={gender}
                  type="radio"
                  label={t(`genders.${gender || "any"}`)}
                  name="gender"
                  value={gender}
                  defaultChecked={(query.get("gender") ?? "") === gender}
                />
              ))}
            </div>
          </fieldset>
          <fieldset>
            <legend className={LEGEND}>{t("salary")}</legend>
            <div className="grid grid-cols-2 gap-2">
              {(["min", "max"] as const).map((end) => (
                <TextField
                  key={end}
                  label={t(end)}
                  name={end}
                  type="number"
                  inputMode="numeric"
                  min={0}
                  max={999_999}
                  defaultValue={query.get(end) ?? ""}
                />
              ))}
            </div>
          </fieldset>
          <fieldset>
            <legend className={LEGEND}>{t("level")}</legend>
            {(["", "3", "4", "5"] as const).map((level) => (
              <Checkbox
                key={level}
                type="radio"
                label={levels(`${level || "2"}.name`)}
                name="level"
                value={level}
                defaultChecked={(query.get("level") ?? "") === level}
              />
            ))}
          </fieldset>
          <fieldset>
            <legend className={LEGEND}>{t("days")}</legend>
            <div className="flex flex-wrap gap-1.5">
              {WEEK.map((day) => (
                <Chip
                  key={day}
                  label={format.dateTime(dateOn(day), { weekday: "short", timeZone: "UTC" })}
                  name="day"
                  value={day}
                  defaultChecked={has("day", String(day))}
                />
              ))}
            </div>
          </fieldset>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <p role="status" className="text-[15px]">
            <b>{t("found", { count: meta.total })}</b>{" "}
            {wishes && <span className="text-muted">{t("for", { wishes })}</span>}
          </p>
          <SelectField label={t("sort")} name="sort" defaultValue={query.get("sort") ?? ""}>
            {(["", "nearest", "salary", "rating"] as const).map((sort) => (
              <option key={sort} value={sort}>
                {t(`sorts.${sort || "match"}`)}
              </option>
            ))}
          </SelectField>
        </div>
        {area && !area.is_live && (
          <Notice tone="info">{t("notLive", { area: area.name })}</Notice>
        )}
        {area && !area.is_live && place && <Waitlist areas={[place]} />}
        {tutors.length === 0 && <EmptyState title={t("emptyTitle")} text={t("emptyText")} />}
        {tutors.map((tutor) => (
          <TutorCard key={tutor.slug} tutor={tutor} />
        ))}
        <Pager
          current={meta.current_page}
          last={meta.last_page}
          href={(page) => {
            const next = new URLSearchParams(query);
            next.set("page", String(page));
            if (page === 1) next.delete("page");
            return searchHref(slug, next);
          }}
          labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
        />
        <section className="mt-2 flex flex-wrap items-center justify-between gap-5 rounded-[20px] bg-brand-dark p-6 text-white">
          <div className="min-w-0 flex-[1_1_320px]">
            <h2 className="text-[19px] font-extrabold">{t("help.title")}</h2>
            <p className="mt-1.5 text-sm text-[#a7bdb8]">{t("help.text")}</p>
          </div>
          <ButtonLink href="/post-requirement" variant="accent">
            {t("help.post")}
          </ButtonLink>
        </section>
      </div>
    </SearchForm>
  );
}
