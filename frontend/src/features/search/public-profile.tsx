import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { Avatar } from "@/components/avatar";
import { JsonLd } from "@/components/json-ld";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable } from "@/components/ui/display";
import { Stars } from "@/features/placements/parts";
import type { Slot } from "@/features/tutors/types";
import { dateOn, SLOTS, WEEK } from "@/features/tutors/week";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { shortList, type TutorSummary } from "./tutor-card";

export type PublicTutor = TutorSummary & {
  about: string | null;
  qualification: string | null;
  city: string | null;
  subject_rows: {
    name: string;
    salary_minor: number | null;
    classes: string[];
    curricula: string[];
  }[];
  availability: { weekday: number; slot: Slot }[];
  reviews: { rating: number; comment: string | null; author: string; created_at: string }[];
};

function Section({ title, note, children }: { title: string; note?: string; children: ReactNode }) {
  return (
    <Card className="flex flex-col gap-3.5 p-6">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-[19px] font-extrabold">{title}</h2>
        {note && <p className="text-[13px] text-muted">{note}</p>}
      </div>
      {children}
    </Card>
  );
}

export async function PublicProfile({ tutor }: { tutor: PublicTutor }) {
  const [t, search, levels, times, format, locale, pricing] = await Promise.all([
    getTranslations("publicProfile"),
    getTranslations("search"),
    getTranslations("verification.levels"),
    getTranslations("profile.slots"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: { rules: { replacement_days: number } } }>("/pricing"),
  ]);
  const money = (minor: number | null) =>
    minor === null ? search("askSalary") : formatMoney(minor, "BDT", locale);
  const free = new Set(tutor.availability.map(({ weekday, slot }) => `${weekday}-${slot}`));
  const online = tutor.teach_mode !== "home";

  return (
    <div className="page-width flex flex-col gap-6 pt-7 pb-16">
      <JsonLd
        data={{
          "@type": "Person",
          name: tutor.name,
          jobTitle: "Tutor",
          knowsAbout: tutor.subjects,
          url: `${process.env.SITE_URL}/tutor/${tutor.slug}`,
          ...(tutor.institution && { affiliation: tutor.institution }),
        }}
      />
      <p className="text-[13px] text-muted">
        <Link href="/tutors" className="font-bold text-primary-ink">
          ← {t("back")}
        </Link>
      </p>

      <Card className="flex flex-wrap items-center gap-6 p-6 sm:p-7">
        <Avatar name={tutor.name} photo={tutor.photo_url} className="size-[104px] text-[34px]" />
        <div className="flex min-w-0 flex-[1_1_300px] flex-col gap-2.5">
          <h1 className="text-[30px] leading-tight font-extrabold tracking-[-0.02em]">
            {tutor.name}
          </h1>
          <p>
            {tutor.headline ??
              [tutor.subjects.join(", "), shortList(tutor.classes)].filter(Boolean).join(" · ")}
          </p>
          <div className="flex flex-wrap gap-1.5">
            <Badge tone="primary">{levels(`${tutor.level}.name`)}</Badge>
            {tutor.rating !== null && <Stars rating={tutor.rating} count={tutor.review_count} />}
            {tutor.female && <Badge tone="warning">{search("femaleTutor")}</Badge>}
            <Badge>{t(`modes.${tutor.teach_mode}`)}</Badge>
          </div>
          <p className="text-sm text-muted">
            {[
              tutor.experience_years !== null && search("years", { count: tutor.experience_years }),
              tutor.institution,
              tutor.qualification,
              tutor.city,
            ]
              .filter(Boolean)
              .join(" · ")}
          </p>
        </div>
      </Card>

      <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div className="flex min-w-0 flex-col gap-5">
          {tutor.about && (
            <Section title={t("about")}>
              <p className="text-[15px] leading-relaxed whitespace-pre-line">{tutor.about}</p>
            </Section>
          )}
          <Section title={t("subjects")}>
            <DataTable
              caption={t("subjects")}
              rows={tutor.subject_rows}
              rowKey={(row) => row.name}
              columns={[
                { key: "name", header: t("subject"), cell: (row) => <b>{row.name}</b> },
                { key: "classes", header: t("classes"), cell: (row) => shortList(row.classes) || "—" },
                { key: "curricula", header: t("curriculum"), cell: (row) => row.curricula.join(", ") || "—" },
                { key: "salary", header: t("salary"), cell: (row) => money(row.salary_minor) },
              ]}
            />
          </Section>
          {tutor.reviews.length > 0 && (
            <Section title={t("reviews")} note={t("reviewsNote")}>
              <ul className="flex flex-col gap-4">
                {tutor.reviews.map((review) => (
                  <li key={review.created_at} className="flex flex-col gap-1 border-t border-line pt-4 first:border-0 first:pt-0">
                    <p className="flex flex-wrap items-center gap-2 text-sm">
                      <Stars rating={review.rating} /> <b>{review.author}</b>
                      <span className="text-xs text-muted">
                        {format.dateTime(new Date(review.created_at), { dateStyle: "medium" })}
                      </span>
                    </p>
                    {review.comment && <p className="text-[15px] leading-relaxed">{review.comment}</p>}
                  </li>
                ))}
              </ul>
            </Section>
          )}
          {free.size > 0 && (
            <Section title={t("availability")} note={t("greenIsFree")}>
              <div
                role="region"
                aria-label={t("availability")}
                tabIndex={0}
                className="relative overflow-x-auto"
              >
                <table className="w-full min-w-[520px] table-fixed border-separate border-spacing-1 text-xs font-bold">
                  <thead>
                    <tr>
                      <td className="w-24" />
                      {WEEK.map((day) => (
                        <th key={day} scope="col">
                          {format.dateTime(dateOn(day), { weekday: "short", timeZone: "UTC" })}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {SLOTS.map((slot) => (
                      <tr key={slot}>
                        <th scope="row" className="text-left text-muted">
                          {times(slot)}
                        </th>
                        {WEEK.map((day) => {
                          const open = free.has(`${day}-${slot}`);
                          return (
                            <td
                              key={day}
                              className={cn("h-9 rounded-lg", open ? "bg-primary" : "bg-surface-2")}
                            >
                              <span className="sr-only">{t(open ? "free" : "busy")}</span>
                            </td>
                          );
                        })}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Section>
          )}
          <Section title={t("verification")}>
            <ul className="flex flex-col gap-3.5 text-sm">
              {([1, 2, 3, 4, 5] as const)
                .filter((level) => level <= tutor.level)
                .map((level) => (
                  <li key={level} className="flex items-center gap-3.5">
                    <span
                      aria-hidden="true"
                      className="flex size-7 flex-none items-center justify-center rounded-full bg-primary font-extrabold text-on-primary"
                    >
                      ✓
                    </span>
                    <span>
                      <b>{levels(`${level}.name`)}</b>{" "}
                      <span className="text-muted">— {t(`checks.${level}`)}</span>
                    </span>
                  </li>
                ))}
            </ul>
            <p className="text-[13px] text-muted">{t("documentsPrivate")}</p>
          </Section>
          {tutor.reviews.length === 0 && (
            <Section title={t("reviews")} note={t("reviewsNote")}>
              <p className="text-sm text-muted">{t("noReviews")}</p>
            </Section>
          )}
        </div>

        <aside className="flex min-w-0 flex-col gap-4">
          <Card className="flex flex-col gap-3.5 p-6">
            <p>
              <span className="text-[28px] font-extrabold">{money(tutor.salary_minor)}</span>
              {tutor.salary_minor !== null && (
                <span className="text-sm text-muted"> {t("fromPerMonth")}</span>
              )}
            </p>
            <ButtonLink href="/post-requirement" size="lg">
              {t("requestDemo")}
            </ButtonLink>
            <p className="text-[13px] leading-normal text-muted">{t("phoneNote")}</p>
          </Card>
          <section className="rounded-[20px] bg-primary-soft p-[22px] text-sm">
            <h2 className="mb-2.5 text-[15px] font-extrabold">{t("safety.title")}</h2>
            <ul className="flex flex-col gap-2.5">
              {(["present", "call", "replacement"] as const).map((key) => (
                <li key={key}>
                  ✓{" "}
                  {t(`safety.${key}`, {
                    days: formatNumber(pricing?.data.rules.replacement_days ?? 30, locale),
                  })}
                </li>
              ))}
            </ul>
            <Link
              href={`/report?tutor=${tutor.slug}`}
              className="mt-3.5 inline-block font-bold underline"
            >
              {t("report")}
            </Link>
          </section>
          <Card className="p-[22px] text-sm">
            <h2 className="mb-2 text-[15px] font-extrabold">{t("areas")}</h2>
            <p>{[...tutor.areas, ...(online ? [search("modes.online")] : [])].join(", ")}</p>
          </Card>
        </aside>
      </div>
    </div>
  );
}
