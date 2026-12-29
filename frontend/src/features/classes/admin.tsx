import { notFound } from "next/navigation";
import { getLocale, getTranslations } from "next-intl/server";
import { Button, ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { BackLink, Notice, TextLink } from "@/features/auth/parts";
import { RefundAction } from "@/features/payments/actions";
import type { RefundReason, RefundStatus } from "@/features/checkout/types";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import type { Permission } from "@/lib/session";
import { ClassRulesForm, CloseByStaff, DecideClassroom, PauseByStaff, type AllClassRules } from "./admin-actions";
import { AudienceBadge, Money, StateBadge, StatusBadge, Times, When } from "./parts";
import type { Classroom, ClassroomStatus, EnrolmentState } from "./types";

type Search = Promise<Record<string, string | string[] | undefined>>;
type Row = Classroom & { reference: string; submitted_at: string | null; month_minor: number };

const TABS: Record<string, Permission> = {
  classrooms: "manage_classes",
  revenue: "approve_payouts",
  refunds: "approve_payouts",
  rules: "change_fees",
};
type Tab = "classrooms" | "revenue" | "refunds" | "rules";

export async function AdminClasses({ searchParams }: { searchParams: Search }) {
  const [t, user, raw] = await Promise.all([getTranslations("adminClasses"), requireArea("admin"), searchParams]);
  const mine = (Object.keys(TABS) as Tab[]).filter((tab) => user.permissions.includes(TABS[tab]));
  const tab = mine.find((item) => item === raw.tab) ?? mine[0];
  return (
    <>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={mine.map((id) => ({ id, href: `/admin/classes?tab=${id}`, label: t(`tabs.${id}`) }))}
      />
      {tab === "classrooms" && <Classrooms raw={raw} />}
      {tab === "revenue" && <Revenue raw={raw} />}
      {tab === "refunds" && <ClassRefunds />}
      {tab === "rules" && <Rules />}
    </>
  );
}

type Raw = Awaited<Search>;
const STATUSES = ["review", "live", "paused", "closed", "draft"] as const;

async function Classrooms({ raw }: { raw: Raw }) {
  const status = STATUSES.find((item) => item === raw.status) ?? "";
  const search = String(raw.search ?? "").slice(0, 60);
  const page = /^[1-9]\d{0,3}$/.test(String(raw.page)) ? String(raw.page) : "";
  const query = (values: Record<string, string>) =>
    new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString();
  const [t, all, locale, answer] = await Promise.all([
    getTranslations("adminClasses"),
    getTranslations("classes"),
    getLocale(),
    apiAsVisitor<{
      data: Row[];
      meta: { current_page: number; last_page: number };
      stats: {
        live: number;
        review: number;
        students: number;
        seats_percent: number | null;
        income_minor: number;
        refunds: number;
      };
    }>(`/admin/classrooms?${query({ status, search, page })}`),
  ]);
  if (!answer) return null;
  const { stats, meta } = answer;
  const number = (value: number) => formatNumber(value, locale);
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
        <StatCard label={t("stats.live")} value={number(stats.live)} />
        <StatCard label={t("stats.review")} value={number(stats.review)} />
        <StatCard label={t("stats.students")} value={number(stats.students)} />
        <StatCard label={t("stats.seats")} value={stats.seats_percent === null ? "—" : `${number(stats.seats_percent)}%`} />
        <StatCard label={t("stats.income")} value={formatMoney(stats.income_minor, "BDT", locale)} />
      </div>
      <form className="flex flex-wrap items-end gap-2.5" key={query({ status, search })}>
        <SelectField label={t("status")} name="status" defaultValue={status}>
          <option value="">{t("anyStatus")}</option>
          {STATUSES.map((item) => (
            <option key={item} value={item}>
              {all(`status.${item}`)}
            </option>
          ))}
        </SelectField>
        <TextField label={t("search")} name="search" type="search" defaultValue={search} />
        <Button type="submit" variant="outline" className="min-h-12">
          {t("show")}
        </Button>
      </form>
      {answer.data.length ? (
        <DataTable
          caption={t("tabs.classrooms")}
          rows={answer.data}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "class",
              header: t("columns.class"),
              cell: (row) => (
                <>
                  <b>{row.title}</b>
                  <span className="block text-[13px] text-muted">
                    {row.reference} · {row.subject}
                  </span>
                </>
              ),
            },
            { key: "teacher", header: t("columns.teacher"), cell: (row) => row.teacher.name },
            {
              key: "seats",
              header: t("columns.seats"),
              cell: (row) => `${number(row.taken)}/${number(row.seats)}`,
            },
            { key: "fee", header: t("columns.fee"), cell: (row) => <Money minor={row.fee_minor} /> },
            { key: "status", header: t("columns.status"), cell: (row) => <StatusBadge status={row.status} /> },
            {
              key: "action",
              header: t("columns.action"),
              cell: (row) => (
                <ButtonLink
                  href={`/admin/classes/${row.id}`}
                  size="sm"
                  variant={row.status === "review" ? "primary" : "outline"}
                  aria-label={t("openOf", { title: row.title })}
                >
                  {t("open")}
                </ButtonLink>
              ),
            },
          ]}
        />
      ) : (
        <EmptyState title={t("empty")} />
      )}
      <Pager
        current={meta.current_page}
        last={meta.last_page}
        href={(next) => `/admin/classes?${query({ tab: "classrooms", status, search, page: String(next) })}`}
        labels={{ pages: all("pages"), previous: all("previous"), next: all("next") }}
      />
    </>
  );
}

async function Revenue({ raw }: { raw: Raw }) {
  const month = /^20\d\d-(0[1-9]|1[0-2])$/.test(String(raw.month)) ? `?month=${raw.month}` : "";
  const [t, locale, answer] = await Promise.all([
    getTranslations("adminClasses"),
    getLocale(),
    apiAsVisitor<{
      data: {
        month: string;
        rows: {
          id: number;
          teacher: string;
          classes: number;
          students: number;
          gross_minor: number;
          teacher_minor: number;
          ilm_minor: number;
        }[];
        listing_minor: number;
      };
    }>(`/admin/class-revenue${month}`),
  ]);
  if (!answer) return null;
  const { rows, listing_minor, month: shown } = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  return (
    <>
      <form className="flex flex-wrap items-end gap-2.5" key={shown}>
        <input type="hidden" name="tab" value="revenue" />
        <TextField label={t("month")} name="month" type="month" defaultValue={shown} />
        <Button type="submit" variant="outline" className="min-h-12">
          {t("show")}
        </Button>
      </form>
      {rows.length ? (
        <DataTable
          caption={t("tabs.revenue")}
          rows={rows}
          rowKey={(row) => String(row.id)}
          columns={[
            { key: "teacher", header: t("columns.teacher"), cell: (row) => <b>{row.teacher}</b> },
            { key: "classes", header: t("columns.classes"), cell: (row) => number(row.classes) },
            { key: "students", header: t("columns.students"), cell: (row) => number(row.students) },
            { key: "gross", header: t("columns.gross"), cell: (row) => <Money minor={row.gross_minor} /> },
            { key: "share", header: t("columns.share"), cell: (row) => <Money minor={row.teacher_minor} /> },
            { key: "ilm", header: t("columns.ilm"), cell: (row) => <Money minor={row.ilm_minor} /> },
          ]}
        />
      ) : (
        <EmptyState title={t("noRevenue")} />
      )}
      <p className="text-[13px] text-muted">
        {t("revenueNote")} {t("listing", { amount: formatMoney(listing_minor, "BDT", locale) })}
      </p>
    </>
  );
}

const REFUND_TONES: Record<RefundStatus, Tone> = {
  open: "warning",
  approved: "info",
  sent: "success",
  declined: "neutral",
};

async function ClassRefunds() {
  const [t, payments, answer] = await Promise.all([
    getTranslations("adminClasses"),
    getTranslations("payments"),
    apiAsVisitor<{
      data: {
        id: number;
        reference: string;
        order: string;
        title: string;
        details: string | null;
        payer: string;
        amount_minor: number;
        reason: RefundReason;
        note: string | null;
        status: RefundStatus;
        facts: { days: number; attended: number; in_policy: boolean };
      }[];
    }>("/admin/class-refunds"),
  ]);
  if (!answer?.data.length) return <EmptyState title={t("noRefunds")} />;
  return (
    <DataTable
      caption={t("tabs.refunds")}
      rows={answer.data}
      rowKey={(row) => String(row.id)}
      columns={[
        {
          key: "request",
          header: t("columns.request"),
          cell: (row) => (
            <>
              <b>{row.payer}</b> · {row.reference}
              <span className="block text-[13px] text-muted">
                {[row.title, row.details, row.note].filter(Boolean).join(" · ")}
              </span>
            </>
          ),
        },
        {
          key: "policy",
          header: t("columns.policy"),
          cell: (row) => (
            <>
              <Badge tone={row.facts.in_policy ? "success" : "warning"}>
                {t(row.facts.in_policy ? "inPolicy" : "outPolicy")}
              </Badge>
              <span className="mt-1 block text-[13px] text-muted">
                {t("facts", { days: row.facts.days, attended: row.facts.attended })}
              </span>
            </>
          ),
        },
        { key: "amount", header: t("columns.amount"), cell: (row) => <Money minor={row.amount_minor} /> },
        {
          key: "status",
          header: t("columns.status"),
          cell: (row) => <Badge tone={REFUND_TONES[row.status]}>{payments(`refundStatus.${row.status}`)}</Badge>,
        },
        {
          key: "action",
          header: t("columns.action"),
          cell: (row) => <RefundAction refund={{ ...row, currency: "BDT" }} />,
        },
      ]}
    />
  );
}

async function Rules() {
  const answer = await apiAsVisitor<{ data: AllClassRules }>("/admin/settings/classes");
  return answer && <ClassRulesForm rules={answer.data} />;
}

type Details = Row & {
  answer: string | null;
  lessons_done: number;
  lessons_cancelled: number;
  students: { id: number; student_name: string; paid_until: string | null; state: EnrolmentState }[];
  posts: { id: number; body: string; created_at: string; to: string | null }[];
};

export async function AdminClassroom({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [t, all, teacher, answer] = await Promise.all([
    getTranslations("adminClasses"),
    getTranslations("classes"),
    getTranslations("classes.teacher"),
    /^\d{1,12}$/.test(id) ? apiAsVisitor<{ data: Details }>(`/admin/classrooms/${id}`) : null,
  ]);
  if (!answer) notFound();
  const room = answer.data;
  const status: ClassroomStatus = room.status;
  return (
    <>
      <BackLink href="/admin/classes">← {t("back")}</BackLink>
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Card className="flex flex-col gap-4">
          <p className="flex flex-wrap items-center gap-2">
            <StatusBadge status={status} /> <AudienceBadge audience={room.audience} />
            <span className="text-[13px] font-bold text-muted">{room.reference}</span>
          </p>
          <h2 className="text-2xl font-extrabold">{room.title}</h2>
          <p className="text-sm">
            <TextLink href={`/tutor/${room.teacher.slug}`}>{room.teacher.name}</TextLink> ·{" "}
            {[room.subject, room.class_level].filter(Boolean).join(" · ")}
          </p>
          <p className="text-sm">
            <b>
              <Times times={room.times} />
            </b>{" "}
            · <When value={room.starts_on} style="day" /> · <Money minor={room.fee_minor} /> {all("perMonth")} ·{" "}
            {teacher("seats", { taken: room.taken, seats: room.seats })}
          </p>
          {room.about && <p className="leading-relaxed whitespace-pre-line">{room.about}</p>}
          <p className="text-[13px] text-muted">
            {t("lessons", { done: room.lessons_done, cancelled: room.lessons_cancelled })}
          </p>
          {room.answer && <Notice tone="info">{room.answer}</Notice>}
          {status === "review" && (
            <div className="flex flex-col gap-3 border-t border-line pt-4">
              <p className="text-sm">{t("checklist")}</p>
              <DecideClassroom id={room.id} />
            </div>
          )}
          {(status === "live" || status === "paused") && (
            <div className="flex flex-wrap gap-2.5 border-t border-line pt-4">
              <PauseByStaff id={room.id} paused={status === "paused"} />
              <CloseByStaff id={room.id} />
            </div>
          )}
        </Card>
        <div className="flex min-w-0 flex-col gap-5">
          <Card>
            <h2 className="mb-1 text-[17px] font-extrabold">{t("columns.students")}</h2>
            {room.students.length ? (
              <ul className="divide-y divide-line">
                {room.students.map((student) => (
                  <li key={student.id} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                    <b>{student.student_name}</b>
                    <StateBadge state={student.state} />
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">{teacher("noStudents")}</p>
            )}
          </Card>
          <Card>
            <h2 className="mb-1 text-[17px] font-extrabold">{t("posts")}</h2>
            {room.posts.length ? (
              <ul className="divide-y divide-line">
                {room.posts.map((post) => (
                  <li key={post.id} className="py-2.5 text-sm">
                    <span className="block text-[13px] text-muted">
                      {post.to ? teacher("to", { name: post.to }) : teacher("everybody")} ·{" "}
                      <When value={post.created_at} />
                    </span>
                    {post.body}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">{all("student.nothing")}</p>
            )}
          </Card>
        </div>
      </div>
    </>
  );
}
