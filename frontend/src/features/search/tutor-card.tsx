import { useLocale, useTranslations } from "next-intl";
import { Avatar } from "@/components/avatar";
import { Badge } from "@/components/ui/display";
import { ButtonLink } from "@/components/ui/button";
import { Stars } from "@/features/placements/parts";
import type { Mode } from "@/features/tutors/types";
import { Link } from "@/i18n/navigation";
import { formatMoney, formatNumber } from "@/lib/format";

export type TutorSummary = {
  slug: string;
  name: string;
  female: boolean;
  photo_url: string | null;
  headline: string | null;
  institution: string | null;
  experience_years: number | null;
  teach_mode: Mode;
  level: 2 | 3 | 4 | 5;
  subjects: string[];
  classes: string[];
  areas: string[];
  salary_minor: number | null;
  match: number | null;
  rating: number | null;
  review_count: number;
};

/** "Class 6 – Class 9" for a long list, every name for a short one. */
export function shortList(names: string[]) {
  return names.length > 3 ? `${names[0]} – ${names.at(-1)}` : names.join(", ");
}

export function TutorCard({ tutor }: { tutor: TutorSummary }) {
  const t = useTranslations("search");
  const levels = useTranslations("verification.levels");
  const locale = useLocale();
  const places = [
    tutor.areas.slice(0, 3).join(", "),
    tutor.teach_mode !== "home" && t("modes.online"),
  ].filter(Boolean);
  const facts = [
    tutor.institution,
    places.join(" + "),
    tutor.experience_years !== null && t("years", { count: tutor.experience_years }),
  ].filter(Boolean);

  return (
    <article className="flex flex-wrap items-center gap-5 rounded-[20px] border border-line bg-surface p-5">
      <Avatar name={tutor.name} photo={tutor.photo_url} />
      <div className="flex min-w-0 flex-[1_1_280px] flex-col gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="text-lg font-extrabold">
            <Link href={`/tutor/${tutor.slug}`} className="hover:underline">
              {tutor.name}
            </Link>
          </h2>
          <Badge tone="primary">{levels(`${tutor.level}.name`)}</Badge>
          {tutor.rating !== null && <Stars rating={tutor.rating} count={tutor.review_count} />}
          {tutor.female && <Badge tone="warning">{t("femaleTutor")}</Badge>}
        </div>
        <p className="text-sm">
          {[tutor.subjects.slice(0, 4).join(", "), shortList(tutor.classes)]
            .filter(Boolean)
            .join(" · ")}
        </p>
        <p className="text-[13px] text-muted">{facts.join(" · ")}</p>
      </div>
      <div className="flex w-full flex-wrap items-center justify-between gap-3 sm:w-auto sm:flex-col sm:items-end">
        <p className="sm:text-right">
          <span className="block text-lg font-extrabold">
            {tutor.salary_minor === null
              ? t("askSalary")
              : formatMoney(tutor.salary_minor, "BDT", locale)}
          </span>
          {tutor.salary_minor !== null && (
            <span className="text-xs text-muted">{t("perMonth")}</span>
          )}
        </p>
        <div className="flex items-center gap-3">
          {tutor.match !== null && (
            <span className="text-[13px] font-extrabold text-primary-ink">
              {t("match", { percent: formatNumber(tutor.match, locale) })}
            </span>
          )}
          <ButtonLink
            href={`/tutor/${tutor.slug}`}
            aria-label={t("viewProfileOf", { name: tutor.name })}
          >
            {t("viewProfile")}
          </ButtonLink>
        </div>
      </div>
    </article>
  );
}
