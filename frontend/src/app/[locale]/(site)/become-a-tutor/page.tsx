import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card, Skeleton } from "@/components/ui/display";
import { RegisterSection } from "@/features/auth/register-section";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { pageTitle } from "@/lib/page-title";
import { homePath } from "@/lib/session";

export const generateMetadata = pageTitle("becomeTutor.meta");

const EXAMPLE_SALARY = 600_000;

/** Someone who is logged in cannot register again. */
async function Join() {
  const [user, t] = await Promise.all([getCurrentUser(), getTranslations("becomeTutor")]);
  if (!user) return <RegisterSection only="tutor" />;
  return (
    <div className="flex flex-col items-start gap-4">
      <h2 className="text-[22px] font-extrabold">{t("already", { name: user.name })}</h2>
      <ButtonLink href={homePath(user)}>{t("open")}</ButtonLink>
    </div>
  );
}

type Quote = { rate_percent: number; fee_minor: number; keep_minor: number };

/** Calculated by the API, so it always matches the fees set by admin. */
async function FeeExample() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("becomeTutor.example"),
    getLocale(),
    apiAsVisitor<{ data: Quote }>(`/pricing/quote?salary_minor=${EXAMPLE_SALARY}`).catch(
      () => null,
    ),
  ]);
  if (!answer) return null;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const { rate_percent, fee_minor, keep_minor } = answer.data;
  const rows = [
    [t("salary"), money(EXAMPLE_SALARY)],
    [t("fee", { rate: formatNumber(rate_percent, locale) }), money(-fee_minor)],
    [t("keep"), money(keep_minor)],
    [t("after"), t("allYours", { amount: money(EXAMPLE_SALARY) })],
  ];
  return (
    <Card className="p-6">
      <h2 className="mb-3 text-xl font-extrabold">
        {t("title", { amount: money(EXAMPLE_SALARY) })}
      </h2>
      <dl className="divide-y divide-line text-[15px]">
        {rows.map(([label, value], index) => (
          <div key={label} className="flex justify-between gap-4 py-3">
            <dt className="text-muted">{label}</dt>
            <dd className={cn("font-bold", index >= 2 && "text-success-ink")}>{value}</dd>
          </div>
        ))}
      </dl>
    </Card>
  );
}

export default function BecomeTutorPage() {
  const t = useTranslations("becomeTutor");
  const levels = useTranslations("verification.levels");
  return (
    <>
      <section className="bg-brand-dark text-white">
        <div className="page-width grid items-start gap-10 py-12 sm:py-16 lg:grid-cols-2">
          <div className="flex flex-col gap-5 lg:pt-10">
            <p className="text-sm font-bold text-brand-mint">{t("eyebrow")}</p>
            <h1 className="text-4xl leading-[1.12] font-extrabold tracking-[-0.02em] sm:text-[52px]">
              {t("title")}
            </h1>
            <p className="max-w-xl text-lg leading-relaxed text-[#d4e2df]">{t("text")}</p>
            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm font-bold text-brand-mint">
              {(["free", "safe", "priority"] as const).map((key) => (
                <li key={key}>✓ {t(`points.${key}`)}</li>
              ))}
            </ul>
          </div>
          <div className="rounded-3xl bg-surface p-6 text-ink sm:p-8">
            <Suspense fallback={<Skeleton className="h-[560px]" />}>
              <Join />
            </Suspense>
          </div>
        </div>
      </section>

      <section id="levels" className="page-width scroll-mt-20 py-14 sm:py-20">
        <h2 className="text-[28px] leading-tight font-extrabold tracking-[-0.02em] sm:text-4xl">
          {t("levelsTitle")}
        </h2>
        <p className="mt-2 text-muted">{t("levelsText")}</p>
        <ol className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          {([1, 2, 3, 4, 5] as const).map((level) => (
            <li
              key={level}
              className="flex flex-col gap-2.5 rounded-[18px] border border-line bg-surface p-5"
            >
              <span
                aria-hidden="true"
                className={cn(
                  "flex size-9 items-center justify-center rounded-full font-extrabold",
                  level === 5
                    ? "bg-brand-amber text-brand-dark"
                    : "bg-primary-soft text-primary-ink",
                )}
              >
                <Digit value={level} />
              </span>
              <h3 className="font-extrabold">{levels(`${level}.name`)}</h3>
              <p className="text-sm leading-normal text-muted">{levels(`${level}.text`)}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="page-width grid items-start gap-5 pb-14 sm:pb-20 lg:grid-cols-3">
        <Suspense fallback={<Skeleton className="h-64" />}>
          <FeeExample />
        </Suspense>
        {(["who", "expect"] as const).map((key) => (
          <Card key={key} className="p-6">
            <h2 className="mb-3 text-xl font-extrabold">{t(`${key}.title`)}</h2>
            <p className="text-[15px] leading-relaxed text-muted">{t(`${key}.text`)}</p>
          </Card>
        ))}
      </section>
    </>
  );
}

async function Digit({ value }: { value: number }) {
  return formatNumber(value, await getLocale());
}
