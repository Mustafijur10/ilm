import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { getTranslations } from "next-intl/server";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Tabs } from "@/components/ui/tabs";
import { AreasPanel } from "@/features/catalog/areas-panel";
import { CategoriesPanel } from "@/features/catalog/categories-panel";
import type { AreaList, Category } from "@/features/catalog/types";
import { apiAsVisitor } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.catalog");

async function Catalog() {
  const [t, areas, categories] = await Promise.all([
    getTranslations("catalog"),
    apiAsVisitor<AreaList>("/admin/areas"),
    apiAsVisitor<{ data: Category[] }>("/admin/categories"),
  ]);
  if (!areas || !categories) return null;
  return (
    <Tabs
      label={t("title")}
      tabs={[
        { id: "areas", label: t("areas"), content: <AreasPanel {...areas} /> },
        {
          id: "categories",
          label: t("categories"),
          content: <CategoriesPanel data={categories.data} />,
        },
      ]}
    />
  );
}

export default function CatalogPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell
      area="admin"
      permission={["manage_catalog"]}
      section={t("website")}
      title={t("catalog")}
    >
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Catalog />
      </Suspense>
    </GatedShell>
  );
}
