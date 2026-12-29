import { getFormatter, getTranslations } from "next-intl/server";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { Pager } from "@/components/ui/pager";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { MarkAllButton, NotificationLink } from "./read-actions";

type List = {
  data: {
    id: number;
    title: string;
    body: string;
    path: string;
    read: boolean;
    created_at: string;
  }[];
  meta: { current_page: number; last_page: number };
};

export async function NotificationList({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { page } = await searchParams;
  const number = typeof page === "string" && /^[1-9]\d{0,5}$/.test(page) ? page : "1";
  const [t, format, list, user] = await Promise.all([
    getTranslations("notifications"),
    getFormatter(),
    apiAsVisitor<List>(`/notifications?page=${number}`),
    getCurrentUser(),
  ]);
  if (!list) return null;
  if (list.data.length === 0) {
    return <EmptyState title={t("emptyTitle")} text={t("emptyText")} />;
  }
  const { current_page: current, last_page: last } = list.meta;

  return (
    <div className="flex w-full max-w-3xl flex-col gap-4">
      {!!user?.unread_notifications && <MarkAllButton />}
      <Card flush className="overflow-hidden">
        <ul className="divide-y divide-line">
          {list.data.map((item) => (
            <li key={item.id}>
              <NotificationLink
                id={item.id}
                path={item.path}
                read={item.read}
                className={cn(
                  "flex flex-col gap-1 px-5 py-4 hover:bg-surface-2",
                  !item.read && "bg-primary-soft",
                )}
              >
                <span className="flex items-start justify-between gap-3">
                  <span className={item.read ? "font-semibold" : "font-extrabold"}>
                    {item.title}
                  </span>
                  {!item.read && <Badge tone="warning">{t("unread")}</Badge>}
                </span>
                <span className="text-sm leading-relaxed">{item.body}</span>
                <time dateTime={item.created_at} className="text-xs text-muted">
                  {format.dateTime(new Date(item.created_at), {
                    day: "numeric",
                    month: "long",
                    year: "numeric",
                    hour: "numeric",
                    minute: "2-digit",
                  })}
                </time>
              </NotificationLink>
            </li>
          ))}
        </ul>
      </Card>
      <Pager
        current={current}
        last={last}
        href={(to) => `/notifications?page=${to}`}
        labels={{ pages: t("pages"), previous: t("previous"), next: t("next") }}
      />
    </div>
  );
}
