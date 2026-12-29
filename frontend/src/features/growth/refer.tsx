import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { buttonClass } from "@/components/ui/button";
import { Badge, Card, EmptyState, StatCard } from "@/components/ui/display";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { CopyLink } from "./marketing-actions";

type Data = {
  link: string;
  as_credit: boolean;
  reward_minor: number;
  credit_minor: number | null;
  earned_minor: number;
  people: { id: number; name: string; joined_at: string; reward_minor: number | null }[];
};

export async function Refer() {
  const [t, format, locale, answer] = await Promise.all([
    getTranslations("refer"),
    getFormatter(),
    getLocale(),
    apiAsVisitor<{ data: Data }>("/referrals"),
  ]);
  if (!answer) return null;
  const { link, as_credit, reward_minor, credit_minor, earned_minor, people } = answer.data;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const message = encodeURIComponent(`${t("message")} ${link}`);
  return (
    <>
      <Card className="flex flex-col gap-4">
        <div>
          <h2 className="text-xl font-extrabold">{t("headline")}</h2>
          <p className="mt-1.5 max-w-2xl text-sm leading-relaxed">
            {t(as_credit ? "textCredit" : "textMoney", { amount: money(reward_minor) })}
          </p>
        </div>
        <CopyLink link={link} label={t("link")} />
        <div className="flex flex-wrap gap-2.5">
          <a href={`https://wa.me/?text=${message}`} target="_blank" rel="noreferrer" className={buttonClass()}>
            {t("whatsapp")}
          </a>
          <a
            href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}`}
            target="_blank"
            rel="noreferrer"
            className={buttonClass({ variant: "outline" })}
          >
            {t("facebook")}
          </a>
        </div>
      </Card>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
        <StatCard label={t("joined")} value={formatNumber(people.length, locale)} />
        <StatCard label={t("earned")} value={money(earned_minor)} />
        {credit_minor !== null && <StatCard label={t("credit")} value={money(credit_minor)} note={t("creditNote")} />}
      </div>
      {people.length === 0 ? (
        <EmptyState title={t("empty")} text={t("emptyText")} />
      ) : (
        <Card>
          <h2 className="mb-1 text-[17px] font-extrabold">{t("people")}</h2>
          <ul className="divide-y divide-line">
            {people.map((person) => (
              <li key={person.id} className="flex items-center justify-between gap-3 py-3 text-sm">
                <span>
                  <b className="block">{person.name}</b>
                  <span className="text-muted">
                    {t("joinedOn", { date: format.dateTime(new Date(person.joined_at), { dateStyle: "medium" }) })}
                  </span>
                </span>
                <Badge tone={person.reward_minor ? "success" : "neutral"}>
                  {person.reward_minor ? `+ ${money(person.reward_minor)}` : t("waiting")}
                </Badge>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </>
  );
}
