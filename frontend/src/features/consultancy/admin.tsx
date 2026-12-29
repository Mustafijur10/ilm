import { getLocale, getTranslations } from "next-intl/server";
import { Button, buttonClass } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { Notice, TextLink } from "@/features/auth/parts";
import { When } from "@/features/classes/parts";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import {
  AddConsultant,
  CategoryForm,
  DecideConsultant,
  DecideDispute,
  RulesForm,
  type AdminCategory,
  type ConsultRules,
} from "./admin-actions";
import { About, BookingBadge, ExpertBadge } from "./parts";
import type { Booking, BookingStatus, ConsultantStatus, Credential, Language, Mode, Proof, Reason } from "./types";

type Raw = Record<string, string | string[] | undefined>;
type Meta = { current_page: number; last_page: number };
type Line = Omit<Booking, "open" | "rating" | "moves"> & {
  client: string | null;
  consultant: { id: number; name: string; title: string | null };
};
type Person = {
  id: number;
  slug: string;
  name: string;
  title: string | null;
  status: ConsultantStatus;
  rating: number | null;
  sessions: number;
  category: string | null;
  proof: Proof | null;
  credentials: Credential[];
};
type FullPerson = Person & {
  focus: string | null;
  about: string | null;
  languages: Language[] | null;
  modes: Mode[] | null;
  fee_minor: number | null;
  minutes: number | null;
  staff_note: string | null;
  phone: string;
  email: string | null;
  gender: "female" | "male" | null;
  warnings: number;
};
type Dispute = {
  id: number;
  from_expert: boolean;
  reason: Reason;
  detail: string | null;
  status: "open" | "refunded" | "declined";
  warned: boolean;
  answer: string | null;
  created_at: string;
  booking: Line;
  client_joined_at: string | null;
  expert_joined_at: string | null;
  left_minor: number;
};

const TABS = {
  bookings: "manage_classes",
  consultants: "manage_classes",
  categories: "change_fees",
  cases: "manage_classes",
  rules: "change_fees",
} as const;
const STATUSES: BookingStatus[] = ["confirmed", "completed", "no_show", "expert_missed", "cancelled"];
const EXPERT_STATUSES: ConsultantStatus[] = ["review", "verified", "returned", "draft", "paused"];

const queryOf = (values: Record<string, string>) =>
  new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString();
const pageOf = (raw: Raw) => (/^[1-9]\d{0,3}$/.test(String(raw.page)) ? String(raw.page) : "");

export async function AdminConsultancy({ searchParams }: { searchParams: Promise<Raw> }) {
  const [t, user, raw] = await Promise.all([getTranslations("consultAdmin"), requireArea("admin"), searchParams]);
  const mine = (Object.keys(TABS) as (keyof typeof TABS)[]).filter((tab) => user.permissions.includes(TABS[tab]));
  const tab = mine.find((item) => item === raw.tab) ?? mine[0];
  return (
    <>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={mine.map((id) => ({ id, href: `/admin/consultancy?tab=${id}`, label: t(`tabs.${id}`) }))}
      />
      {tab === "bookings" && <Bookings raw={raw} />}
      {tab === "consultants" && (/^\d{1,12}$/.test(String(raw.id)) ? <OneConsultant id={String(raw.id)} /> : <Consultants raw={raw} />)}
      {tab === "categories" && <Categories />}
      {tab === "cases" && <Cases />}
      {tab === "rules" && <Rules />}
    </>
  );
}

async function Filter<Item extends string>({
  tab,
  status,
  search,
  items,
}: {
  tab: string;
  status: string;
  search: string;
  items: { id: Item; name: string }[];
}) {
  const t = await getTranslations("consultAdmin");
  return (
    <form className="flex flex-wrap items-end gap-2.5" key={status + search}>
      <input type="hidden" name="tab" value={tab} />
      <SelectField label={t("columns.status")} name="status" defaultValue={status}>
        <option value="">{t("any")}</option>
        {items.map(({ id, name }) => (
          <option key={id} value={id}>
            {name}
          </option>
        ))}
      </SelectField>
      <TextField label={t("search")} name="search" type="search" defaultValue={search} />
      <Button type="submit" variant="outline" className="min-h-12">
        {t("show")}
      </Button>
    </form>
  );
}

async function Pages({ meta, tab, status, search }: { meta: Meta; tab: string; status: string; search: string }) {
  const t = await getTranslations("consult");
  return (
    <Pager
      current={meta.current_page}
      last={meta.last_page}
      href={(page) => `/admin/consultancy?${queryOf({ tab, status, search, page: String(page) })}`}
      labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
    />
  );
}

async function Bookings({ raw }: { raw: Raw }) {
  const status = STATUSES.find((item) => item === raw.status) ?? "";
  const search = String(raw.search ?? "").slice(0, 60);
  const [t, names, locale, answer] = await Promise.all([
    getTranslations("consultAdmin"),
    getTranslations("consult.status"),
    getLocale(),
    apiAsVisitor<{
      data: Line[];
      meta: Meta;
      stats: { sessions: number; paid_minor: number; commission_minor: number; review: number; no_show_percent: number | null };
    }>(`/admin/consultancy?${queryOf({ status, search, page: pageOf(raw) })}`),
  ]);
  if (!answer) return null;
  const { stats } = answer;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("stats.sessions")} value={formatNumber(stats.sessions, locale)} />
        <StatCard
          label={t("stats.paid")}
          value={money(stats.paid_minor)}
          note={t("stats.commission", { amount: money(stats.commission_minor) })}
        />
        <StatCard label={t("stats.review")} value={formatNumber(stats.review, locale)} />
        <StatCard
          label={t("stats.missed")}
          value={stats.no_show_percent === null ? "—" : `${formatNumber(stats.no_show_percent, locale, 1)}%`}
        />
      </div>
      <Notice tone="info">{t("privacy")}</Notice>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <Filter tab="bookings" status={status} search={search} items={STATUSES.map((id) => ({ id, name: names(id) }))} />
        <a
          href={`/api/v1/admin/consultancy/export?${queryOf({ status, search })}`}
          className={buttonClass({ variant: "outline" })}
        >
          {t("export")}
        </a>
      </div>
      {answer.data.length ? (
        <DataTable
          caption={t("tabs.bookings")}
          rows={answer.data}
          rowKey={(row) => String(row.id)}
          columns={[
            { key: "id", header: t("columns.booking"), cell: (row) => <b>{row.reference}</b> },
            {
              key: "client",
              header: t("columns.client"),
              cell: (row) => (
                <>
                  {row.client ?? t("privateClient")}
                  <span className="block text-[13px] text-muted">{row.category}</span>
                </>
              ),
            },
            {
              key: "consultant",
              header: t("columns.consultant"),
              cell: (row) => (
                <>
                  {row.consultant.name}
                  <span className="block text-[13px] text-muted">
                    <About booking={row} />
                  </span>
                </>
              ),
            },
            { key: "when", header: t("columns.when"), cell: (row) => <When value={row.starts_at} /> },
            { key: "fee", header: t("columns.fee"), cell: (row) => money(row.price_minor) },
            { key: "status", header: t("columns.status"), cell: (row) => <BookingBadge status={row.status} /> },
          ]}
        />
      ) : (
        <EmptyState title={t("noBookings")} />
      )}
      <Pages meta={answer.meta} tab="bookings" status={status} search={search} />
    </>
  );
}

async function Consultants({ raw }: { raw: Raw }) {
  const status = EXPERT_STATUSES.find((item) => item === raw.status) ?? "";
  const search = String(raw.search ?? "").slice(0, 60);
  const [t, consult, locale, answer] = await Promise.all([
    getTranslations("consultAdmin"),
    getTranslations("consult"),
    getLocale(),
    apiAsVisitor<{ data: Person[]; meta: Meta }>(
      `/admin/consultancy/consultants?${queryOf({ status, search, page: pageOf(raw) })}`,
    ),
  ]);
  if (!answer) return null;
  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <Filter
          tab="consultants"
          status={status}
          search={search}
          items={EXPERT_STATUSES.map((id) => ({ id, name: consult(`expertStatus.${id}`) }))}
        />
        <AddConsultant />
      </div>
      {answer.data.length ? (
        <DataTable
          caption={t("tabs.consultants")}
          rows={answer.data}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "name",
              header: t("columns.consultant"),
              cell: (row) => (
                <>
                  <b>{row.name}</b>
                  <span className="block text-[13px] text-muted">{row.title}</span>
                </>
              ),
            },
            { key: "category", header: t("columns.category"), cell: (row) => row.category ?? "—" },
            {
              key: "paper",
              header: t("columns.paper"),
              cell: (row) =>
                row.credentials.length
                  ? row.credentials.map((paper) => (
                      <span key={paper.id} className="block">
                        {consult(`papers.${paper.kind}`)} {paper.number}
                      </span>
                    ))
                  : "—",
            },
            {
              key: "rating",
              header: t("columns.rating"),
              cell: (row) => (row.rating === null ? "—" : formatNumber(row.rating, locale, 1)),
            },
            { key: "sessions", header: t("columns.sessions"), cell: (row) => formatNumber(row.sessions, locale) },
            { key: "status", header: t("columns.status"), cell: (row) => <ExpertBadge status={row.status} /> },
            {
              key: "action",
              header: t("columns.action"),
              cell: (row) => (
                <TextLink href={`/admin/consultancy?tab=consultants&id=${row.id}`} aria-label={t("openOf", { name: row.name })}>
                  {t("open")}
                </TextLink>
              ),
            },
          ]}
        />
      ) : (
        <EmptyState title={t("noConsultants")} />
      )}
      <Pages meta={answer.meta} tab="consultants" status={status} search={search} />
    </>
  );
}

async function OneConsultant({ id }: { id: string }) {
  const [t, consult, locale, answer] = await Promise.all([
    getTranslations("consultAdmin"),
    getTranslations("consult"),
    getLocale(),
    apiAsVisitor<{ data: FullPerson }>(`/admin/consultancy/consultants/${id}`),
  ]);
  if (!answer) return <EmptyState title={t("noConsultants")} />;
  const { data: person } = answer;
  const facts = [
    [t("columns.category"), person.category],
    [t("phone"), person.phone],
    [t("email"), person.email],
    [t("gender"), person.gender && consult(person.gender)],
    [t("languages"), person.languages?.map((item) => consult(`languages.${item}`)).join(", ")],
    [t("modes"), person.modes?.map((item) => consult(`modes.${item}`)).join(", ")],
    [
      t("columns.fee"),
      person.fee_minor !== null &&
        `${formatMoney(person.fee_minor, "BDT", locale)} / ${consult("minutes", { count: person.minutes ?? 0 })}`,
    ],
    [t("columns.sessions"), formatNumber(person.sessions, locale)],
    [t("warnings"), formatNumber(person.warnings, locale)],
  ] as const;
  return (
    <>
      <TextLink href="/admin/consultancy?tab=consultants" className="self-start text-sm">
        ← {t("tabs.consultants")}
      </TextLink>
      <Card className="flex flex-col gap-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-xl font-extrabold">{person.name}</h2>
            <p className="text-sm text-muted">{person.title}</p>
          </div>
          <ExpertBadge status={person.status} />
        </div>
        <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
          {facts.map(([label, value]) => (
            <div key={label}>
              <dt className="text-[13px] text-muted">{label}</dt>
              <dd className="font-bold break-words">{value || "—"}</dd>
            </div>
          ))}
        </dl>
        {person.focus && <p className="text-sm font-bold">{person.focus}</p>}
        {person.about && <p className="text-sm leading-relaxed whitespace-pre-line">{person.about}</p>}
        <div>
          <h3 className="font-extrabold">{t("columns.paper")}</h3>
          {person.proof && person.proof !== "none" && (
            <p className="text-[13px] text-muted">{t("needs", { paper: consult(`papers.${person.proof}`) })}</p>
          )}
          <ul className="mt-2 divide-y divide-line">
            {person.credentials.map((paper) => (
              <li key={paper.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                <Badge tone="primary">{consult(`papers.${paper.kind}`)}</Badge>
                <span className="min-w-0 flex-1 break-words">
                  <b>{paper.title}</b> {paper.number}
                </span>
                <a
                  href={`/api/v1/admin/consultancy/credentials/${paper.id}`}
                  target="_blank"
                  rel="noreferrer"
                  aria-label={t("seeOf", { title: paper.title })}
                  className="font-extrabold text-primary hover:underline"
                >
                  {t("see")}
                </a>
              </li>
            ))}
          </ul>
        </div>
        {person.staff_note && <Notice tone="info">{person.staff_note}</Notice>}
        <div className="flex flex-wrap gap-2.5">
          {(person.status === "review" || person.status === "paused") && <DecideConsultant id={person.id} to="verified" />}
          {person.status === "review" && <DecideConsultant id={person.id} to="returned" />}
          {person.status === "verified" && <DecideConsultant id={person.id} to="paused" />}
        </div>
      </Card>
    </>
  );
}

async function Categories() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("consultAdmin"),
    getLocale(),
    apiAsVisitor<{ data: AdminCategory[] }>("/admin/consultancy/categories"),
  ]);
  const consult = await getTranslations("consult");
  if (!answer) return null;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-2xl text-sm text-muted">{t("categoriesText")}</p>
        <CategoryForm />
      </div>
      <DataTable
        caption={t("tabs.categories")}
        rows={answer.data}
        rowKey={(row) => String(row.id)}
        columns={[
          {
            key: "name",
            header: t("columns.category"),
            cell: (row) => (
              <>
                <b>{locale === "bn" ? row.name_bn : row.name_en}</b>
                <span className="mt-1 flex flex-wrap gap-1.5">
                  {row.is_private && <Badge tone="info">{t("private")}</Badge>}
                  {row.is_featured && <Badge tone="primary">{t("featured")}</Badge>}
                </span>
              </>
            ),
          },
          { key: "count", header: t("columns.experts"), cell: (row) => formatNumber(row.consultants_count, locale) },
          {
            key: "range",
            header: t("columns.range"),
            cell: (row) =>
              row.consultants_min_fee_minor === null || row.consultants_max_fee_minor === null
                ? "—"
                : `${money(row.consultants_min_fee_minor)} – ${money(row.consultants_max_fee_minor)}`,
          },
          { key: "proof", header: t("columns.proof"), cell: (row) => (row.proof === "none" ? t("noProof") : consult(`papers.${row.proof}`)) },
          { key: "commission", header: t("columns.commission"), cell: (row) => `${formatNumber(row.commission_percent, locale)}%` },
          {
            key: "on",
            header: t("columns.on"),
            cell: (row) => <Badge tone={row.is_active ? "success" : "neutral"}>{t(row.is_active ? "on" : "off")}</Badge>,
          },
          { key: "action", header: t("columns.action"), cell: (row) => <CategoryForm category={row} /> },
        ]}
      />
    </>
  );
}

async function Cases() {
  const [t, reasons, locale, answer] = await Promise.all([
    getTranslations("consultAdmin"),
    getTranslations("consult.reasons"),
    getLocale(),
    apiAsVisitor<{ data: Dispute[] }>("/admin/consultancy/disputes"),
  ]);
  if (!answer) return null;
  if (!answer.data.length) return <EmptyState title={t("noCases")} text={t("noCasesText")} />;
  return (
    <ul className="flex flex-col gap-4">
      {answer.data.map((item) => (
        <li key={item.id}>
          <Card className="flex flex-col gap-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <h2 className="font-extrabold">{reasons(item.reason)}</h2>
                <p className="text-[13px] text-muted">
                  {t(item.from_expert ? "fromExpert" : "fromClient")} · <When value={item.created_at} />
                </p>
              </div>
              <Badge tone={item.status === "open" ? "warning" : item.status === "refunded" ? "success" : "neutral"}>{t(`case.${item.status}`)}</Badge>
            </div>
            <p className="text-sm">
              <b>{item.booking.reference}</b> · {item.booking.client ?? t("privateClient")} · {item.booking.consultant.name} ·{" "}
              <When value={item.booking.starts_at} />
            </p>
            {item.detail && <p className="text-sm leading-relaxed break-words">{item.detail}</p>}
            <p className="text-[13px] text-muted">
              {t("columns.client")}: {item.client_joined_at ? <When value={item.client_joined_at} /> : t("didNotCome")} ·{" "}
              {t("columns.consultant")}: {item.expert_joined_at ? <When value={item.expert_joined_at} /> : t("didNotCome")}
            </p>
            {item.answer && <Notice tone="info">{item.answer}</Notice>}
            {item.status === "open" && (
              <DecideDispute id={item.id} reference={item.booking.reference} left={formatMoney(item.left_minor, "BDT", locale)} />
            )}
          </Card>
        </li>
      ))}
    </ul>
  );
}

async function Rules() {
  const answer = await apiAsVisitor<{ data: ConsultRules }>("/admin/settings/consult");
  return answer && <RulesForm rules={answer.data} />;
}
