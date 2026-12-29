import { getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { Button, ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { LoginTextsForm, SendLogin, type LoginTexts } from "./admin-actions";
import { Money, When } from "./parts";

type State = "set" | "waiting" | "expired" | "failed" | "unpaid";
type Account = {
  id: number;
  name: string;
  phone: string;
  login_sent_at: string | null;
  created_at: string;
  state: State;
};
type Overview = {
  stats: {
    sent: number;
    set_percent: number | null;
    failed: number;
    expired: number;
    transfers: number;
    review: number;
  };
  failed: Account[];
  expired: Account[];
  transfers: { key: string; amount_minor: number; order: string; title: string; payer: string; created_at: string }[];
  review: { id: number; title: string; teacher: string; submitted_at: string | null }[];
  temporary_hours: number;
};
type Raw = Record<string, string | string[] | undefined>;

const TABS = ["action", "accounts", "messages"] as const;
const TONES: Record<State, Tone> = {
  set: "success",
  waiting: "info",
  expired: "warning",
  failed: "danger",
  unpaid: "neutral",
};

export async function AdminAccess({ searchParams }: { searchParams: Promise<Raw> }) {
  const raw = await searchParams;
  const tab = TABS.find((item) => item === raw.tab) ?? "action";
  const [t, locale, answer] = await Promise.all([
    getTranslations("access"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/admin/access"),
  ]);
  if (!answer) return null;
  const { stats } = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
        <StatCard label={t("stats.sent")} value={number(stats.sent)} />
        <StatCard label={t("stats.set")} value={stats.set_percent === null ? "—" : `${number(stats.set_percent)}%`} />
        <StatCard label={t("stats.failed")} value={number(stats.failed)} />
        <StatCard label={t("stats.expired")} value={number(stats.expired)} />
        <StatCard label={t("stats.transfers")} value={number(stats.transfers)} />
      </div>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={TABS.map((id) => ({ id, href: `/admin/access?tab=${id}`, label: t(`tabs.${id}`) }))}
      />
      {tab === "action" && <NeedsAction data={answer.data} />}
      {tab === "accounts" && <Accounts raw={raw} />}
      {tab === "messages" && <Messages hours={answer.data.temporary_hours} />}
    </>
  );
}

function Group({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Card>
      <h2 className="mb-1 text-[17px] font-extrabold">{title}</h2>
      <ul className="divide-y divide-line">{children}</ul>
    </Card>
  );
}

const row = "flex flex-wrap items-center gap-3 py-3 text-sm";

async function NeedsAction({ data }: { data: Overview }) {
  const [t, user] = await Promise.all([getTranslations("access"), requireArea("admin")]);
  if (!data.failed.length && !data.expired.length && !data.transfers.length && !data.review.length) {
    return <EmptyState title={t("nothing")} />;
  }
  return (
    <div className="grid items-start gap-5 xl:grid-cols-2">
      {(["failed", "expired"] as const).map(
        (kind) =>
          data[kind].length > 0 && (
            <Group key={kind} title={t(kind)}>
              {data[kind].map((account) => (
                <li key={account.id} className={row}>
                  <span className="min-w-0 flex-1">
                    <b className="block">{account.name}</b>
                    <span className="text-muted">
                      <span dir="ltr">{account.phone}</span>
                      {account.login_sent_at && (
                        <>
                          {" · "}
                          <When value={account.login_sent_at} />
                        </>
                      )}
                    </span>
                  </span>
                  <SendLogin id={account.id} name={account.name} />
                </li>
              ))}
            </Group>
          ),
      )}
      {data.transfers.length > 0 && (
        <Group title={t("transfers")}>
          {data.transfers.map((payment) => (
            <li key={payment.key} className={row}>
              <span className="min-w-0 flex-1">
                <b className="block">
                  {payment.payer} · <Money minor={payment.amount_minor} />
                </b>
                <span className="text-muted">
                  {payment.order} · {payment.title}
                </span>
              </span>
              {user.permissions.includes("approve_payouts") && (
                <ButtonLink href="/admin/payments?tab=checking" size="sm" variant="outline">
                  {t("check")}
                </ButtonLink>
              )}
            </li>
          ))}
        </Group>
      )}
      {data.review.length > 0 && (
        <Group title={t("review")}>
          {data.review.map((room) => (
            <li key={room.id} className={row}>
              <span className="min-w-0 flex-1">
                <b className="block">{room.title}</b>
                <span className="text-muted">{room.teacher}</span>
              </span>
              <ButtonLink href={`/admin/classes/${room.id}`} size="sm" aria-label={`${t("check")}: ${room.title}`}>
                {t("check")}
              </ButtonLink>
            </li>
          ))}
        </Group>
      )}
    </div>
  );
}

const STATES = ["set", "waiting", "expired", "failed", "unpaid"] as const;

async function Accounts({ raw }: { raw: Raw }) {
  const state = STATES.find((item) => item === raw.state) ?? "";
  const search = String(raw.search ?? "").slice(0, 60);
  const page = /^[1-9]\d{0,3}$/.test(String(raw.page)) ? String(raw.page) : "";
  const query = (values: Record<string, string>) =>
    new URLSearchParams(Object.entries(values).filter(([, value]) => value)).toString();
  const [t, all, answer] = await Promise.all([
    getTranslations("access"),
    getTranslations("classes"),
    apiAsVisitor<{ data: (Account & { classes: string[] })[]; meta: { current_page: number; last_page: number } }>(
      `/admin/access/accounts?${query({ state, search, page })}`,
    ),
  ]);
  if (!answer) return null;
  return (
    <>
      <form className="flex flex-wrap items-end gap-2.5" key={query({ state, search })}>
        <input type="hidden" name="tab" value="accounts" />
        <SelectField label={t("columns.state")} name="state" defaultValue={state}>
          <option value="">{t("anyState")}</option>
          {STATES.map((item) => (
            <option key={item} value={item}>
              {t(`state.${item}`)}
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
          caption={t("tabs.accounts")}
          rows={answer.data}
          rowKey={(account) => String(account.id)}
          columns={[
            {
              key: "student",
              header: t("columns.student"),
              cell: (account) => (
                <>
                  <b>{account.name}</b>
                  <span dir="ltr" className="block text-[13px] text-muted">
                    {account.phone}
                  </span>
                </>
              ),
            },
            { key: "classes", header: t("columns.classes"), cell: (account) => account.classes.join(", ") || "—" },
            {
              key: "state",
              header: t("columns.state"),
              cell: (account) => <Badge tone={TONES[account.state]}>{t(`state.${account.state}`)}</Badge>,
            },
            {
              key: "sent",
              header: t("columns.sent"),
              cell: (account) => (account.login_sent_at ? <When value={account.login_sent_at} /> : "—"),
            },
            {
              key: "action",
              header: t("columns.action"),
              cell: (account) => <SendLogin id={account.id} name={account.name} />,
            },
          ]}
        />
      ) : (
        <EmptyState title={t("empty")} />
      )}
      <Pager
        current={answer.meta.current_page}
        last={answer.meta.last_page}
        href={(next) => `/admin/access?${query({ tab: "accounts", state, search, page: String(next) })}`}
        labels={{ pages: all("pages"), previous: all("previous"), next: all("next") }}
      />
    </>
  );
}

async function Messages({ hours }: { hours: number }) {
  const [t, texts] = await Promise.all([
    getTranslations("access"),
    apiAsVisitor<{ data: LoginTexts }>("/admin/settings/logins"),
  ]);
  return (
    <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      {texts && <LoginTextsForm texts={texts.data} />}
      <Card>
        <h2 className="mb-3 text-[17px] font-extrabold">{t("rules")}</h2>
        <ul className="flex flex-col gap-2 text-sm">
          {(["rule1", "rule2", "rule3", "rule4"] as const).map((rule) => (
            <li key={rule}>✓ {t(rule, { hours })}</li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
