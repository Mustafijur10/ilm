import { getTranslations } from "next-intl/server";
import { Badge, Card, DataTable } from "@/components/ui/display";
import { Notice, TextLink } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import type { PageContent } from "@/lib/content";
import { NewPage } from "./page-editor";

type Row = {
  id: number;
  slug: string;
  kind: PageContent["kind"];
  in_footer: boolean;
  title: string;
  is_live: boolean;
  has_draft: boolean;
};

export function pageAddress({ slug, kind }: { slug: string; kind: PageContent["kind"] }) {
  return slug === "home" ? "/" : kind === "custom" ? `/pages/${slug}` : `/${slug}`;
}

export async function AdminPages() {
  const [t, content, answer] = await Promise.all([
    getTranslations("adminPages"),
    getTranslations("adminContent"),
    apiAsVisitor<{ data: { pages: Row[]; items: Record<string, number> } }>("/admin/pages"),
  ]);
  if (!answer) return null;
  const { pages, items } = answer.data;
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted">{t("intro")}</p>
        <NewPage />
      </div>
      <Notice tone="info">{t("lawyer")}</Notice>
      <DataTable
        caption={t("title")}
        rows={pages}
        rowKey={({ id }) => String(id)}
        columns={[
          {
            key: "title",
            header: t("page"),
            cell: (page) => (
              <TextLink href={`/admin/pages/${page.id}`} className="inline-block py-1">
                {page.title}
              </TextLink>
            ),
          },
          {
            key: "address",
            header: t("address"),
            cell: (page) => <span className="text-muted">{pageAddress(page)}</span>,
          },
          { key: "kind", header: t("kind"), cell: ({ kind }) => t(`kinds.${kind}`) },
          {
            key: "status",
            header: t("status"),
            cell: (page) => (
              <span className="flex flex-wrap gap-1.5">
                <Badge tone={page.is_live ? "success" : "neutral"}>
                  {t(page.is_live ? "live" : "hidden")}
                </Badge>
                {page.has_draft && <Badge tone="warning">{t("draft")}</Badge>}
              </span>
            ),
          },
        ]}
      />
      <Card className="flex flex-col gap-3">
        <h2 className="text-[17px] font-extrabold">{t("reusable")}</h2>
        <ul className="flex flex-col gap-2">
          {(["faq", "team", "milestone"] as const).map((kind) => (
            <li key={kind}>
              <TextLink href={`/admin/content/${kind}`}>{content(`kinds.${kind}`)}</TextLink>{" "}
              <span className="text-sm text-muted">
                {content("count", { count: items[kind] ?? 0 })}
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </>
  );
}
