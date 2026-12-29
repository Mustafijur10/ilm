import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { AreaOptions } from "@/components/area-options";
import { Button } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import type { AreaNode } from "@/features/auth/register-form";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import type { AccountStatus } from "@/lib/session";
import { ReviewPanel } from "./review-panel";
import type { Level, TutorDetails } from "./types";

const TABS = ["all", "pending", "verified", "suspended"] as const;
type Tab = (typeof TABS)[number];

type List = {
  data: {
    id: number;
    name: string;
    gender: "female" | "male" | null;
    status: AccountStatus;
    institution: string | null;
    areas: string[];
    subjects: string[];
    level: number;
    waiting_level: Level | null;
    submitted_at: string | null;
  }[];
  meta: { current_page: number; last_page: number };
  counts: Record<Tab, number>;
};

type Query = { tab: Tab; area_id?: string; gender?: string; q?: string; page?: string };

function paramsOf(query: Partial<Query> & { user?: string }) {
  return new URLSearchParams(
    Object.entries(query).filter((entry): entry is [string, string] => Boolean(entry[1])),
  );
}

export async function TutorList({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const text = (name: string, pattern: RegExp) => {
    const value = raw[name];
    return typeof value === "string" && pattern.test(value) ? value : undefined;
  };
  const query: Query = {
    tab: TABS.find((tab) => tab === raw.tab) ?? "pending",
    area_id: text("area_id", /^\d{1,9}$/),
    gender: text("gender", /^(female|male)$/),
    q: text("q", /^.{1,60}$/),
    page: text("page", /^[1-9]\d{0,5}$/),
  };
  const [t, format, locale, list, areas] = await Promise.all([
    getTranslations("tutors"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<List>(`/admin/tutors?${paramsOf(query)}`),
    apiAsVisitor<{ data: AreaNode[] }>("/areas"),
  ]);
  if (!list) return null;

  const selected = text("user", /^\d{1,15}$/) ?? list.data[0]?.id;
  const details = selected
    ? await apiAsVisitor<{ data: TutorDetails }>(`/admin/tutors/${selected}`)
    : null;
  const number = (value: number) => formatNumber(value, locale);
  const href = (changes: Partial<Query> & { user?: string }) =>
    `/admin/tutors?${paramsOf({ ...query, ...changes })}`;

  return (
    <>
      <nav
        aria-label={t("filter")}
        className="flex max-w-full gap-1 self-start overflow-x-auto rounded-xl border border-line bg-surface p-1"
      >
        {TABS.map((tab) => (
          <Link
            key={tab}
            href={href({ tab, page: undefined })}
            aria-current={tab === query.tab ? "page" : undefined}
            className={cn(
              "flex min-h-10 items-center rounded-[10px] px-4 text-sm font-bold whitespace-nowrap",
              tab === query.tab ? "bg-primary text-on-primary" : "text-muted",
            )}
          >
            {t(`tabs.${tab}`)} {number(list.counts[tab])}
          </Link>
        ))}
      </nav>

      <form
        key={href({ page: undefined })}
        className="grid items-end gap-3 xs:grid-cols-2 lg:grid-cols-[1fr_1fr_1.5fr_auto]"
      >
        <input type="hidden" name="tab" value={query.tab} />
        <SelectField label={t("area")} name="area_id" defaultValue={query.area_id ?? ""}>
          <option value="">{t("allAreas")}</option>
          {areas?.data.map((city) => (
            <AreaOptions key={city.id} areas={[{ ...city, children: [] }, ...city.children]} />
          ))}
        </SelectField>
        <SelectField label={t("gender")} name="gender" defaultValue={query.gender ?? ""}>
          <option value="">{t("anyGender")}</option>
          <option value="female">{t("genders.female")}</option>
          <option value="male">{t("genders.male")}</option>
        </SelectField>
        <TextField label={t("search")} name="q" type="search" defaultValue={query.q} />
        <Button type="submit" variant="outline" className="min-h-12">
          {t("show")}
        </Button>
      </form>

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div className="flex min-w-0 flex-col gap-4">
          {list.data.length === 0 ? (
            <EmptyState title={t("emptyTitle")} text={t("emptyText")} />
          ) : (
            <DataTable
              caption={t("caption")}
              rows={list.data}
              rowKey={(row) => String(row.id)}
              selectedKey={String(details?.data.id)}
              columns={[
                {
                  key: "tutor",
                  header: t("columns.tutor"),
                  cell: (row) => (
                    <Link
                      href={`${href({ user: String(row.id) })}#review`}
                      aria-current={row.id === details?.data.id ? "true" : undefined}
                      className="block py-1 hover:underline"
                    >
                      <span className="block font-bold">{row.name}</span>
                      <span className="text-xs text-muted">
                        {[row.institution, row.gender && t(`genders.${row.gender}`)]
                          .filter(Boolean)
                          .join(" · ")}
                      </span>
                    </Link>
                  ),
                },
                {
                  key: "areas",
                  header: t("columns.areas"),
                  cell: (row) => row.areas.join(", ") || "—",
                },
                {
                  key: "subjects",
                  header: t("columns.subjects"),
                  cell: (row) => row.subjects.join(", ") || "—",
                },
                {
                  key: "level",
                  header: t("columns.level"),
                  cell: (row) => (
                    <Badge tone="primary">{t("level", { n: number(row.level) })}</Badge>
                  ),
                },
                {
                  key: "submitted",
                  header: t("columns.submitted"),
                  cell: (row) =>
                    row.submitted_at
                      ? format.dateTime(new Date(row.submitted_at), {
                          day: "numeric",
                          month: "short",
                          hour: "numeric",
                          minute: "2-digit",
                        })
                      : "—",
                },
                {
                  key: "status",
                  header: t("columns.status"),
                  cell: (row) =>
                    row.status === "suspended" ? (
                      <Badge tone="danger">{t("account.suspended")}</Badge>
                    ) : row.waiting_level ? (
                      <Badge tone="info">{t(`waiting.${row.waiting_level}`)}</Badge>
                    ) : (
                      <Badge>{t(`account.${row.status}`)}</Badge>
                    ),
                },
              ]}
            />
          )}
          {list.meta.last_page > 1 && (
            <nav aria-label={t("pages")} className="flex justify-between text-sm font-bold">
              {list.meta.current_page > 1 ? (
                <Link href={href({ page: String(list.meta.current_page - 1) })}>
                  ← {t("previous")}
                </Link>
              ) : (
                <span />
              )}
              {list.meta.current_page < list.meta.last_page && (
                <Link href={href({ page: String(list.meta.current_page + 1) })}>
                  {t("next")} →
                </Link>
              )}
            </nav>
          )}
        </div>
        {details && (
          <Card id="review" aria-label={t("review")} className="flex flex-col gap-4">
            <ReviewPanel key={details.data.id} tutor={details.data} />
          </Card>
        )}
      </div>
    </>
  );
}
