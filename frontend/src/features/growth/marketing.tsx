import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { Badge, Card, DataTable, EmptyState, StatCard, type Tone } from "@/components/ui/display";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { CampaignForm, CopyLink, DeleteCampaign, type Campaign, type Lists } from "./marketing-actions";
import type { Channel } from "./types";

type Row = { channel: Channel | null; requests: number; started: number; spend_minor: number };
type Data = {
  stats: {
    requests: number;
    requests_before: number;
    tutors: number;
    female_percent: number | null;
    spend_minor: number;
    cost_per_start_minor: number | null;
  };
  channels: Row[];
  waitlist: { id: number; name: string; people: number; open: boolean }[];
  campaigns: Campaign[];
  referrals: { people: number; rewarded: number; tutor_reward_minor: number; guardian_credit_minor: number };
  lists: Lists;
};

const TONES: Record<Campaign["state"], Tone> = {
  draft: "neutral",
  scheduled: "info",
  running: "success",
  ended: "neutral",
  sent: "success",
};

/** "2027-03-10": today in Bangladesh. */
const today = () => new Date(Date.now() + 6 * 60 * 60 * 1000).toISOString().slice(0, 10);

export async function Marketing() {
  const [t, roles, format, locale, answer] = await Promise.all([
    getTranslations("marketing"),
    getTranslations("roles"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: Data }>("/admin/marketing"),
  ]);
  if (!answer) return null;
  const { stats, channels, waitlist, campaigns, referrals, lists } = answer.data;
  const day = today();
  const number = (value: number) => formatNumber(value, locale);
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const percent = (part: number, whole: number) => (whole ? `${number(Math.round((100 * part) / whole))}%` : "—");
  const date = (value: string) => format.dateTime(new Date(value), { dateStyle: "medium", timeZone: "UTC" });
  const starts = channels.reduce((sum, { started }) => sum + started, 0);
  const growth = stats.requests_before
    ? Math.round((100 * (stats.requests - stats.requests_before)) / stats.requests_before)
    : null;
  const most = Math.max(1, ...waitlist.map(({ people }) => people));

  function facts(item: Campaign) {
    if (item.kind === "link") {
      return [t(`channel.${item.channel}`), `${date(item.starts_on)}${item.ends_on ? ` – ${date(item.ends_on)}` : ""}`];
    }
    return [
      t("kinds.sms"),
      [item.role && roles(item.role), item.level, item.area].filter(Boolean).join(", "),
      item.sends_at && format.dateTime(new Date(item.sends_at), { dateStyle: "medium", timeStyle: "short" }),
      item.recipients !== null && t("reached", { count: item.recipients }),
    ];
  }

  return (
    <>
      <p className="text-sm text-muted">{t("thisMonth")}</p>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          label={t("requests")}
          value={number(stats.requests)}
          note={
            growth === null
              ? undefined
              : t("growth", { percent: `${growth < 0 ? "−" : "+"}${number(Math.abs(growth))}` })
          }
        />
        <StatCard
          label={t("tutors")}
          value={number(stats.tutors)}
          note={stats.female_percent === null ? undefined : t("female", { percent: number(stats.female_percent) })}
        />
        <StatCard label={t("spend")} value={money(stats.spend_minor)} note={t("spendNote")} />
        <StatCard
          label={t("costPer")}
          value={stats.cost_per_start_minor === null ? "—" : money(stats.cost_per_start_minor)}
          note={t("allChannels")}
        />
      </div>

      <section className="flex flex-col gap-3">
        <div>
          <h2 className="text-[17px] font-extrabold">{t("channels")}</h2>
          <p className="text-[13px] text-muted">{t("channelsNote")}</p>
        </div>
        <DataTable
          caption={t("channels")}
          rows={channels.filter((row) => row.channel || row.requests)}
          rowKey={({ channel }) => channel ?? "unknown"}
          columns={[
            { key: "channel", header: t("channelLabel"), cell: (row) => <b>{t(`channel.${row.channel ?? "unknown"}`)}</b> },
            { key: "requests", header: t("columns.requests"), cell: (row) => number(row.requests) },
            { key: "started", header: t("columns.started"), cell: (row) => number(row.started) },
            { key: "conversion", header: t("columns.conversion"), cell: (row) => percent(row.started, row.requests) },
            { key: "spend", header: t("columns.spend"), cell: (row) => (row.spend_minor ? money(row.spend_minor) : "—") },
            {
              key: "cost",
              header: t("costPer"),
              cell: (row) => (row.started ? money(Math.round(row.spend_minor / row.started)) : "—"),
            },
            {
              key: "share",
              header: t("columns.share"),
              cell: (row) => (
                <span className="flex items-center gap-2">
                  <span aria-hidden="true" className="h-2.5 w-20">
                    <span
                      className="block h-full rounded-r-[4px] bg-chart-1"
                      style={{ width: `${starts ? (100 * row.started) / starts : 0}%` }}
                    />
                  </span>
                  {percent(row.started, starts)}
                </span>
              ),
            },
          ]}
        />
      </section>

      <div className="grid items-start gap-5 lg:grid-cols-[1fr_1.4fr]">
        <div className="flex flex-col gap-5">
          <Card>
            <h2 className="text-[17px] font-extrabold">{t("waitlist")}</h2>
            <p className="mb-3.5 text-[13px] text-muted">{t("waitlistNote")}</p>
            {waitlist.length === 0 && <p className="text-sm text-muted">{t("nobodyWaits")}</p>}
            <ul className="flex flex-col gap-3 text-sm">
              {waitlist.map((area) => (
                <li key={area.id}>
                  <p className="flex justify-between gap-3">
                    <span>{area.name}</span>
                    <b>{number(area.people)}</b>
                  </p>
                  <span
                    aria-hidden="true"
                    className="mt-1 block h-2.5 rounded-r-[4px] bg-chart-1"
                    style={{ width: `${(100 * area.people) / most}%` }}
                  />
                </li>
              ))}
            </ul>
          </Card>
          <Card className="flex flex-col gap-2 text-sm leading-relaxed">
            <h2 className="text-[17px] font-extrabold">{t("referrals")}</h2>
            <p>{t("referralTutor", { amount: money(referrals.tutor_reward_minor) })}</p>
            <p>{t("referralGuardian", { amount: money(referrals.guardian_credit_minor) })}</p>
            <p className="text-muted">{t("referralCount", { people: referrals.people, rewarded: referrals.rewarded })}</p>
          </Card>
        </div>
        <section className="flex min-w-0 flex-col gap-3">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-[17px] font-extrabold">{t("campaigns")}</h2>
            <CampaignForm lists={lists} today={day} />
          </div>
          {campaigns.length === 0 && <EmptyState title={t("noCampaigns")} text={t("noCampaignsText")} />}
          <ul className="flex flex-col gap-3">
            {campaigns.map((item) => (
              <li key={item.id}>
                <Card className="flex flex-col gap-3">
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <h3 className="font-extrabold">{item.name}</h3>
                      <p className="text-[13px] text-muted">{facts(item).filter(Boolean).join(" · ")}</p>
                      {item.note && <p className="mt-1 text-[13px]">{item.note}</p>}
                    </div>
                    <Badge tone={TONES[item.state]}>{t(`states.${item.state}`)}</Badge>
                  </div>
                  {item.kind === "link" && !item.is_draft && <CopyLink link={item.link} label={t("linkOf", { name: item.name })} />}
                  <div className="flex flex-wrap items-center gap-2.5 text-sm">
                    <span className="flex-1">{t("joined", { count: item.people })}</span>
                    {item.state !== "sent" && (
                      <>
                        <CampaignForm campaign={item} lists={lists} today={day} />
                        <DeleteCampaign id={item.id} name={item.name} />
                      </>
                    )}
                  </div>
                </Card>
              </li>
            ))}
          </ul>
        </section>
      </div>
    </>
  );
}
