import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { AreaOptions } from "@/components/area-options";
import { Button, ButtonLink } from "@/components/ui/button";
import { Badge, Card, EmptyState, type Tone } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { getAreas } from "@/lib/catalog";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { ManualMatch, type Candidate } from "./admin-actions";
import { CloseRequirement } from "./guardian-actions";
import { StatusBadge, useShortFacts } from "./requirement-facts";
import { isActive, type Requirement } from "./types";

type RequirementCard = Requirement & {
  /** Set while paid matching waits for its shortlist. */
  assisted_due_at: string | null;
  /** A free replacement is promised by this time. */
  replacement_due_at: string | null;
  applied: number;
  shortlisted: number;
  demo_at: string | null;
};

const COLUMNS = {
  needs_match: "warning",
  applications: "info",
  shortlisted: "info",
  demo: "primary",
  started: "success",
} satisfies Record<string, Tone>;
type Column = keyof typeof COLUMNS;

type Board = {
  data: Record<Column, { count: number; cards: RequirementCard[] }>;
  open: number;
  stale: number;
  categories: { id: number; name: string }[];
};

type Details = {
  data: RequirementCard & {
    guardian: { name: string; phone: string };
    candidates: Candidate[];
  };
};

function Facts({ item }: { item: Requirement }) {
  return <p className="mt-0.5 text-[13px] text-muted">{useShortFacts()(item)}</p>;
}

export async function RequirementsBoard({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const id = (name: string) => (/^\d{1,9}$/.test(String(raw[name])) ? String(raw[name]) : "");
  const [area, category, job] = [id("area_id"), id("category_id"), id("job")];
  const filters = new URLSearchParams({
    ...(area && { area_id: area }),
    ...(category && { category_id: category }),
  });
  const locale = await getLocale();
  const [t, format, cities, board, details] = await Promise.all([
    getTranslations("board"),
    getFormatter(),
    getAreas(locale),
    apiAsVisitor<Board>(`/admin/requirements?${filters}`),
    job ? apiAsVisitor<Details>(`/admin/requirements/${job}`) : null,
  ]);
  if (!board) return null;
  const chosen = details?.data;
  const time = (value: string) =>
    format.dateTime(new Date(value), { dateStyle: "medium", timeStyle: "short" });

  function note(column: Column, card: RequirementCard) {
    if (column === "applications") return t("notes.applications", { count: card.applied });
    if (column === "shortlisted") return t("notes.shortlisted", { count: card.shortlisted });
    if (column === "demo") return t("notes.demo", { time: card.demo_at ? time(card.demo_at) : "" });
    if (column === "started") return t("notes.started");
    return t(card.status === "waitlisted" ? "notes.waitlisted" : "notes.needs_match");
  }

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <p className="text-sm text-muted">
          {t.rich("summary", {
            open: board.open,
            stale: board.stale,
            b: (text) => <b className="text-ink">{text}</b>,
          })}
        </p>
        <div className="flex flex-wrap items-end gap-2.5">
          <form className="flex flex-wrap items-end gap-2.5">
            <SelectField label={t("area")} name="area_id" defaultValue={area} key={`a${area}`}>
              <option value="">{t("allAreas")}</option>
              {cities.map((city) => (
                <AreaOptions key={city.id} areas={city.children} />
              ))}
            </SelectField>
            <SelectField
              label={t("category")}
              name="category_id"
              defaultValue={category}
              key={`c${category}`}
            >
              <option value="">{t("allCategories")}</option>
              {board.categories.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </SelectField>
            <Button type="submit" variant="outline" className="min-h-12">
              {t("show")}
            </Button>
          </form>
          <ButtonLink href="/admin/requirements/new" className="min-h-12">
            {t("add")}
          </ButtonLink>
        </div>
      </div>

      <div
        role="region"
        aria-label={t("board")}
        tabIndex={0}
        className="relative grid grid-cols-[repeat(5,minmax(210px,1fr))] gap-3.5 overflow-x-auto pb-1"
      >
        {(Object.keys(COLUMNS) as Column[]).map((column) => {
          const { count, cards } = board.data[column];
          return (
            <section key={column} className="flex flex-col gap-2.5 rounded-2xl bg-surface-2 p-3">
              <div className="flex items-center justify-between px-1">
                <h2 className="text-[13px] font-extrabold">{t(`columns.${column}`)}</h2>
                <Badge tone={COLUMNS[column]}>{formatNumber(count, locale)}</Badge>
              </div>
              {cards.map((card) => (
                <Link
                  key={card.id}
                  href={`/admin/requirements?${new URLSearchParams([...filters, ["job", String(card.id)]])}#match`}
                  aria-current={String(card.id) === job || undefined}
                  className={cn(
                    "flex flex-col gap-1.5 rounded-xl border bg-surface p-3 hover:border-primary",
                    String(card.id) === job
                      ? "border-primary"
                      : column === "needs_match"
                        ? "border-accent"
                        : "border-line",
                  )}
                >
                  <span className="text-xs font-bold text-muted">
                    {card.reference} · {format.relativeTime(new Date(card.created_at))}
                  </span>
                  <span className="text-sm leading-snug font-bold">{card.title}</span>
                  <span className="text-xs text-muted">
                    {card.area ?? t("online")} · {formatMoney(card.salary_minor, "BDT", locale)}
                  </span>
                  <span
                    className={cn(
                      "text-xs font-bold",
                      column === "needs_match" ? "text-accent-ink" : "text-muted",
                    )}
                  >
                    {note(column, card)}
                  </span>
                  {card.replacement_due_at && (
                    <span className="text-xs font-bold text-danger">
                      {t("replacementDue", { time: time(card.replacement_due_at) })}
                    </span>
                  )}
                  {card.assisted_due_at && (
                    <span className="text-xs font-bold text-danger">
                      {t("assistedDue", { time: time(card.assisted_due_at) })}
                    </span>
                  )}
                </Link>
              ))}
              {count === 0 && <p className="px-1 py-3 text-xs text-muted">{t("nothing")}</p>}
              {count > cards.length && (
                <p className="px-1 text-xs text-muted">{t("more", { count: count - cards.length })}</p>
              )}
            </section>
          );
        })}
      </div>

      {chosen && (
        <Card id="match" key={chosen.id} className="flex scroll-mt-24 flex-col gap-4 p-[22px]">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h2 className="text-[17px] font-extrabold">
                {t("manual", { reference: chosen.reference })}
              </h2>
              <p className="mt-0.5 text-sm">
                {chosen.title} · {formatMoney(chosen.salary_minor, "BDT", locale)}
              </p>
              <Facts item={chosen} />
              <p className="mt-0.5 text-[13px]">
                {t.rich("guardian", {
                  name: chosen.guardian.name,
                  phone: chosen.guardian.phone,
                  b: (text) => <b>{text}</b>,
                })}
              </p>
              {chosen.note && <p className="mt-0.5 text-[13px]">{chosen.note}</p>}
            </div>
            <StatusBadge status={chosen.status} />
          </div>
          {isActive(chosen.status) &&
            (chosen.candidates.length ? (
              <ManualMatch requirement={chosen.id} salaryMinor={chosen.salary_minor} candidates={chosen.candidates} />
            ) : (
              <EmptyState title={t("noCandidates")} text={t("noCandidatesText")} />
            ))}
          {isActive(chosen.status) && <CloseRequirement id={chosen.id} staff />}
        </Card>
      )}
    </>
  );
}
