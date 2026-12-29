import { getLocale, getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { PostRequirement } from "@/features/matching/post-requirement";
import { getCurrentUser } from "@/lib/auth";
import { getAreas, getSubjects } from "@/lib/catalog";
import { pageTitle } from "@/lib/page-title";
import { isWaiting } from "@/lib/session";

export const generateMetadata = pageTitle("requirement.meta");

async function Form() {
  // Asks for the user first: without a visitor, as in a build, nothing is loaded.
  const user = await getCurrentUser();
  const locale = await getLocale();
  const [cities, options] = await Promise.all([getAreas(locale), getSubjects(locale)]);
  const person = user && {
    name: user.name,
    guardian: user.role === "guardian" && (user.status === "active" || isWaiting(user)),
    waiting: isWaiting(user),
  };
  return <PostRequirement person={person} cities={cities} options={options} />;
}

export default async function PostRequirementPage() {
  const t = await getTranslations("requirement");
  return (
    <div className="page-width grid items-start gap-7 pt-10 pb-20 lg:grid-cols-[minmax(0,1fr)_340px]">
      <div className="flex min-w-0 flex-col gap-5">
        <div>
          <h1 className="text-3xl leading-tight font-extrabold tracking-[-0.02em] sm:text-[34px]">
            {t("title")}
          </h1>
          <p className="mt-2 text-[15px] text-muted">{t("intro")}</p>
        </div>
        <Suspense fallback={<Skeleton className="h-[560px]" />}>
          <Form />
        </Suspense>
      </div>
      <aside className="rounded-[20px] bg-brand-dark p-6 text-white">
        <h2 className="font-extrabold">{t("whatNext")}</h2>
        <ol className="mt-3.5 flex list-decimal flex-col gap-2 pl-4 text-sm leading-relaxed text-[#d4e2df]">
          {([1, 2, 3, 4] as const).map((item) => (
            <li key={item}>{t(`nexts.${item}`)}</li>
          ))}
        </ol>
      </aside>
    </div>
  );
}
