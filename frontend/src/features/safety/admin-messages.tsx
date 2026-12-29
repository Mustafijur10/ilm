import { getFormatter, getTranslations } from "next-intl/server";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { LinkTabs } from "@/components/ui/link-tabs";
import { Pager } from "@/components/ui/pager";
import { apiAsVisitor } from "@/lib/auth";
import { AnswerMessage } from "./actions";

type Message = {
  id: number;
  name: string;
  phone: string;
  role: "guardian" | "tutor" | "family" | "school";
  topic: "find_tutor" | "fees" | "replacement" | "partnership" | "other";
  message: string;
  locale: "bn" | "en";
  note: string | null;
  answered_at: string | null;
  answered_by: string | null;
  created_at: string;
};

export async function AdminMessages({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = await searchParams;
  const tab = raw.tab === "answered" ? "answered" : "new";
  const page = /^\d{1,5}$/.test(String(raw.page)) ? String(raw.page) : "1";
  const [t, contact, shell, format, list] = await Promise.all([
    getTranslations("adminMessages"),
    getTranslations("contactPage"),
    getTranslations("notifications"),
    getFormatter(),
    apiAsVisitor<{
      data: Message[];
      meta: { current_page: number; last_page: number };
      waiting: number;
    }>(`/admin/messages?tab=${tab}&page=${page}`),
  ]);
  if (!list) return null;
  const time = (value: string) =>
    format.dateTime(new Date(value), { dateStyle: "medium", timeStyle: "short" });

  return (
    <>
      <LinkTabs
        label={t("view")}
        current={tab}
        tabs={[
          { id: "new", href: "/admin/messages", label: t("new", { count: list.waiting }) },
          { id: "answered", href: "/admin/messages?tab=answered", label: t("answered") },
        ]}
      />
      {list.data.length === 0 && <EmptyState title={t(tab === "new" ? "none" : "noneAnswered")} />}
      {list.data.map((item) => (
        <Card key={item.id} className="flex max-w-4xl flex-col gap-2.5">
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <h2 className="text-base font-extrabold">{item.name}</h2>
            <Badge tone="primary">{contact(`topics.${item.topic}`)}</Badge>
            <span className="text-muted">
              {contact(`roles.${item.role}`)} · {t(`languages.${item.locale}`)} ·{" "}
              {time(item.created_at)}
            </span>
          </div>
          <p className="text-[15px] leading-relaxed whitespace-pre-line">{item.message}</p>
          <div className="flex flex-wrap items-center gap-3">
            <a href={`tel:${item.phone}`} className="font-bold text-primary-ink hover:underline">
              {item.phone}
            </a>
            {item.answered_at ? (
              <p className="text-sm text-muted">
                {t("doneBy", { name: item.answered_by ?? "—", time: time(item.answered_at) })}
                {item.note && ` · ${item.note}`}
              </p>
            ) : (
              <AnswerMessage id={item.id} name={item.name} />
            )}
          </div>
        </Card>
      ))}
      <Pager
        current={list.meta.current_page}
        last={list.meta.last_page}
        href={(next) => `/admin/messages?tab=${tab}&page=${next}`}
        labels={{ pages: shell("pages"), previous: shell("previous"), next: shell("next") }}
      />
    </>
  );
}
