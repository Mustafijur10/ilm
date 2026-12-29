import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Card, Skeleton } from "@/components/ui/display";
import { ReportSection } from "@/features/safety/report-section";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("report.title");

export default async function ReportPage({ searchParams }: PageProps<"/[locale]/report">) {
  const t = await getTranslations("report");
  return (
    <div className="page-width grid items-start gap-7 pt-10 pb-20 lg:grid-cols-[minmax(0,1fr)_340px]">
      <div className="flex min-w-0 flex-col gap-5">
        <div>
          <h1 className="text-3xl leading-tight font-extrabold tracking-[-0.02em] sm:text-[38px]">
            {t("title")}
          </h1>
          <p className="mt-2 leading-relaxed text-muted">{t("intro")}</p>
        </div>
        <Suspense fallback={<Skeleton className="h-[560px]" />}>
          <ReportSection searchParams={searchParams} />
        </Suspense>
      </div>
      <Card className="p-6 text-sm">
        <h2 className="text-base font-extrabold">{t("next.title")}</h2>
        <ol className="mt-3 flex list-decimal flex-col gap-2 pl-4 leading-relaxed">
          {([1, 2, 3] as const).map((step) => (
            <li key={step}>{t(`next.${step}`)}</li>
          ))}
        </ol>
      </Card>
    </div>
  );
}
