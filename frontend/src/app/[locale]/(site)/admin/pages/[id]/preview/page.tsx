import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { PageView } from "@/features/content/page-view";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import type { PageContent } from "@/lib/content";

export const metadata: Metadata = { robots: { index: false } };

type Props = PageProps<"/[locale]/admin/pages/[id]/preview">;

async function Preview({ params }: Pick<Props, "params">) {
  await requireArea("admin", { permission: ["edit_pages"] });
  const { id } = await params;
  const [t, page] = await Promise.all([
    getTranslations("adminPages"),
    /^\d+$/.test(id)
      ? apiAsVisitor<{ data: PageContent }>(`/admin/pages/${id}/preview`)
      : null,
  ]);
  if (!page) notFound();
  return (
    <>
      <p role="status" className="bg-accent-soft px-5 py-2.5 text-center text-sm font-bold text-accent-ink">
        {t("previewNote")}{" "}
        <Link href={`/admin/pages/${id}`} className="underline">
          {t("backToEditor")}
        </Link>
      </p>
      <PageView page={page.data} />
    </>
  );
}

export default function PreviewPage({ params }: Props) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
      <Preview params={params} />
    </Suspense>
  );
}
