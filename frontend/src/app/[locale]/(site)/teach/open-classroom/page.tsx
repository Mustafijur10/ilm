import type { Metadata } from "next";
import { getLocale, getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/display";
import { EarningsPreview } from "@/features/classes/earnings";
import type { ClassRules } from "@/features/classes/types";
import { Eyebrow } from "@/features/content/parts";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { formatNumber } from "@/lib/format";

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("classes.open");
  return { title: t("meta"), description: t("text") };
}

async function Content() {
  const [t, all, locale, user, answer] = await Promise.all([
    getTranslations("classes.open"),
    getTranslations("classes"),
    getLocale(),
    getCurrentUser(),
    apiAsVisitor<{ rules: ClassRules }>("/classrooms"),
  ]);
  const percent = answer?.rules.teacher_percent ?? 90;
  const number = (value: number) => formatNumber(value, locale);
  const teacher = user?.role === "tutor";
  return (
    <section className="bg-brand-dark text-white">
      <div className="page-width grid items-center gap-10 py-14 lg:grid-cols-2 lg:py-20">
        <div className="flex min-w-0 flex-col items-start gap-5">
          <Eyebrow onDark>{t("keep", { percent: number(percent) })}</Eyebrow>
          <h1 className="text-[34px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[48px]">{t("title")}</h1>
          <p className="text-lg leading-relaxed text-[#c8dad6]">{t("text")}</p>
          <ol className="flex flex-col gap-4">
            {(["1", "2", "3", "4"] as const).map((step) => (
              <li key={step} className="flex items-center gap-3.5 font-bold">
                <span
                  aria-hidden="true"
                  className="flex size-9 flex-none items-center justify-center rounded-full bg-brand-amber text-sm font-extrabold text-brand-dark"
                >
                  {number(Number(step))}
                </span>
                {all(`stepsTeacher.${step}`, { percent: number(percent) })}
              </li>
            ))}
          </ol>
          <ButtonLink href={teacher ? "/teacher/classrooms/new" : "/become-a-tutor"} size="lg" variant="accent">
            {t(teacher ? "start" : "register")}
          </ButtonLink>
        </div>
        <EarningsPreview percent={percent} />
      </div>
    </section>
  );
}

export default function OpenClassroomPage() {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[700px]" />}>
      <Content />
    </Suspense>
  );
}
