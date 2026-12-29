import { notFound } from "next/navigation";
import { getLocale, getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Card, Skeleton } from "@/components/ui/display";
import { BackLink, Heading, Notice } from "@/features/auth/parts";
import { JoinForm } from "@/features/classes/join-form";
import { getClassroom } from "@/features/classes/load";
import { Money, Times } from "@/features/classes/parts";
import { getCurrentUser } from "@/lib/auth";
import { getSubjects } from "@/lib/catalog";
import { formatNumber } from "@/lib/format";
import { pageTitle } from "@/lib/page-title";
import { areaOf, LEARNERS } from "@/lib/session";

export const generateMetadata = pageTitle("classes.joinPage.meta");

type Props = PageProps<"/[locale]/classes/[slug]/join">;

async function Join({ params, searchParams }: Props) {
  const [{ slug }, { trial }] = await Promise.all([params, searchParams]);
  const locale = await getLocale();
  const [t, all, classroom, user, { class_levels }] = await Promise.all([
    getTranslations("classes.joinPage"),
    getTranslations("classes"),
    getClassroom(slug),
    getCurrentUser(),
    getSubjects(locale),
  ]);
  if (!classroom) notFound();
  const allowed = !user || LEARNERS.includes(areaOf(user));
  const steps = user
    ? (["step1", "step3", "step5"] as const).slice(0, 2)
    : (["step1", "step2", "step3", "step4", "step5"] as const);
  return (
    <>
      <BackLink href={`/classes/${slug}`}>← {all("details")}</BackLink>
      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <Card className="flex flex-col gap-5 sm:p-8">
          <Heading title={t("title", { title: classroom.title })} />
          {allowed ? (
            <JoinForm
              classroom={classroom}
              levels={class_levels}
              account={user?.name ?? null}
              student={user?.role === "student" ? user.name : ""}
              startWithTrial={trial === "1"}
            />
          ) : (
            <Notice tone="error">{t("other")}</Notice>
          )}
        </Card>
        <div className="flex flex-col gap-5">
          <Card className="flex flex-col gap-2 text-sm">
            <h2 className="text-[13px] font-bold text-muted">{t("summary")}</h2>
            <p className="text-lg leading-snug font-extrabold">{classroom.title}</p>
            <p>{classroom.teacher.name}</p>
            <p className="text-muted">
              <Times times={classroom.times} />
            </p>
            <p className="mt-1 border-t border-line pt-3">
              <b className="text-xl">
                <Money minor={classroom.fee_minor} />
              </b>{" "}
              {all("perMonth")}
            </p>
          </Card>
          <Card>
            <h2 className="mb-3 font-extrabold">{t("steps")}</h2>
            <ol className="flex flex-col gap-3 text-sm">
              {steps.map((step, index) => (
                <li key={step} className="flex items-center gap-3 font-semibold">
                  <span
                    aria-hidden="true"
                    className="flex size-7 flex-none items-center justify-center rounded-full bg-primary-soft text-xs font-extrabold text-primary-ink"
                  >
                    {formatNumber(index + 1, locale)}
                  </span>
                  {t(step)}
                </li>
              ))}
            </ol>
          </Card>
        </div>
      </div>
    </>
  );
}

export default function JoinPage(props: Props) {
  return (
    <div className="page-width flex flex-col gap-5 pt-8 pb-20">
      <Suspense fallback={<Skeleton className="h-[600px]" />}>
        <Join {...props} />
      </Suspense>
    </div>
  );
}
